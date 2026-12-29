<?php

namespace App\Modules\FactoryCosts\Support;

use App\Models\Business;
use App\Modules\CoopProfit\Support\Split;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\FactoryOrders\Support\FactoryFigures;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWageLine;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M70.04 What a product costs: read from the vouchers of production, the work of
 * the makers and the ledger, nothing is stored but how the factory shares what
 * belongs to no order.
 *
 *  - materials: worth of what was made (vouchers factory_run); the good pieces
 *    carry the spoilt ones already. waste: runs without one good piece (5230).
 *  - wages: work_entries of the order by the day of the work, reckoned (5140)
 *    and not yet reckoned (open) apart; work without an order that names a
 *    product counts for that product. More or less by hand goes where the
 *    voucher of the reckoning put it: an order, or common.
 *  - others: what stands in the ledger on headings of costs for the order, but
 *    the wages of the makers.
 *  - common: wages and other costs of production that name no order. Shared among
 *    the products only when the business says how; else they stand apart.
 *  - one: all of it divided by the good pieces, so the weighted average.
 *
 * Quantities are thousandths of the product's own unit, sums paisa. Every sum
 * here is of the days asked for; without days it is of all time and then what
 * is reckoned is to the paisa what the ledger has. Added by hand (batch 42).
 */
final class ProductCosts
{
    public const NONE = 'none';

    public const WORTH = 'worth';

    public const PIECES = 'pieces';

    /** How common costs are shared. */
    public const SHARES = [self::NONE, self::WORTH, self::PIECES];

    private const PARTS = ['materials', 'waste', 'wages', 'open', 'others'];

    /** Beside one row of costs: a piece of the parts a product or an order can have. */
    private const EMPTY = ['good' => 0, 'spoilt' => 0, 'runs' => 0, 'materials' => 0, 'waste' => 0, 'wages' => 0, 'open' => 0, 'unrated' => 0, 'others' => 0];

    public static function sharing(Business $b): string
    {
        $how = data_get($b->settings, 'factory_costs.share');

        return in_array($how, self::SHARES, true) ? $how : self::NONE;
    }

    public static function setSharing(Business $b, string $how): void
    {
        DB::transaction(function () use ($b, $how) {
            $row = Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();
            $was = self::sharing($row);

            if ($was !== $how && in_array($how, self::SHARES, true)) {
                $row->forceFill(['settings' => ['factory_costs' => ['share' => $how] + (array) data_get($row->settings, 'factory_costs', [])] + (array) ($row->settings ?? [])])->save();
                Audit::record('commerce.factory.cost.sharing', $row, summary: (string) __('factory_costs.audit.sharing', ['how' => __('factory_costs.sharing.'.$how, [], 'bn')], 'bn'), changes: ['share' => [$was, $how]], business: $row);
            }

            $b->setRawAttributes($row->getAttributes(), true);
        });
    }

    /**
     * Every product that was made or cost something in these days.
     *
     * @return array{products: list<array<string, mixed>>, common: array{wages: int, open: int, unrated: int, hand: int, others: int, kinds: array<string, int>}, pool: int, shared: int, share: string, sums: array<string, int>, elsewhere: int} products: item, good, spoilt, runs, materials, waste, wages, open, unrated, others, shared, total, one (null without a good piece); common: what names no order, pool its sum; elsewhere: other costs of the business, not in here
     */
    public static function report(Business $b, ?string $from = null, ?string $to = null): array
    {
        $data = self::collect($b, $from, $to);
        $rows = [];

        foreach ($data['rows'] as $r) {
            $id = $r['item_id'];
            $rows[$id] ??= self::EMPTY;

            foreach (array_keys(self::EMPTY) as $k) {
                $rows[$id][$k] += $r[$k];
            }
        }

        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_keys($rows))->with(['baseUnit', 'packUnit', 'stockCost'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $share = self::sharing($b);
        $common = $data['common'];
        $pool = $common['wages'] + $common['open'] + $common['hand'] + $common['others'];
        // Only what has good pieces can carry a part.
        $weights = $share === self::NONE ? [] : array_filter(array_map(fn (array $r) => $r['good'] > 0 ? $r[$share === self::WORTH ? 'materials' : 'good'] : 0, $rows));
        $parts = $weights === [] ? [] : Split::by($pool, $weights);

        foreach ($rows as $id => $r) {
            $rows[$id] = self::whole(['item' => $items[$id]] + $r + ['shared' => $parts[$id] ?? 0]);
        }

        usort($rows, fn (array $x, array $y) => strcmp(mb_strtolower((string) $x['item']->name), mb_strtolower((string) $y['item']->name)));

        return ['products' => $rows, 'common' => $common, 'pool' => $pool, 'shared' => (int) array_sum($parts), 'share' => $share, 'elsewhere' => $data['elsewhere'],
            'sums' => array_combine($k = [...self::PARTS, 'shared', 'total'], array_map(fn (string $x) => (int) array_sum(array_column($rows, $x)), $k))];
    }

    /**
     * One product: its row of report() and each production order with the cost of
     * one piece, and what each run took of materials.
     *
     * @return array{row: ?array<string, mixed>, orders: list<array<string, mixed>>, without: array<string, int>, dearest: ?array<string, mixed>, cheapest: ?array<string, mixed>, store: ?int, sell: ?int, left: ?int} orders: order and the keys of a row without "shared", list runs; without: wages of this product that name no order; store: moving average of the stock, sell: price of the item, left: sell less one
     */
    public static function product(Business $b, Item $item, ?string $from = null, ?string $to = null): array
    {
        $report = self::report($b, $from, $to);
        $row = collect($report['products'])->first(fn (array $r) => (string) $r['item']->getKey() === (string) $item->getKey());
        $rows = array_filter(self::collect($b, $from, $to)['rows'], fn (array $r) => $r['item_id'] === (string) $item->getKey());
        $orders = Orders::query($b)->whereIn('id', array_filter(array_column($rows, 'order_id')))->with('operation')->get()->keyBy(fn (FactoryOrder $o) => (string) $o->getKey());
        [$out, $without] = [[], ['wages' => 0, 'open' => 0, 'unrated' => 0]];

        foreach ($rows as $r) {
            if ($r['order_id'] === null) {
                $without = array_map(fn (string $k) => $r[$k], array_combine($k = array_keys($without), $k));

                continue;
            }

            $out[] = self::whole(['order' => $orders[$r['order_id']]] + $r + ['shared' => 0]);
        }

        usort($out, fn (array $x, array $y) => [$y['order']->start_on, (string) $y['order']->getKey()] <=> [$x['order']->start_on, (string) $x['order']->getKey()]);
        $made = collect($out)->whereNotNull('one')->sortBy('one')->values();
        $sell = (float) $item->sell_price > 0 ? Num::parse((string) $item->sell_price, 2) : null;
        $held = $item->stockCost;
        $qty = $held === null ? 0 : Num::parse((string) $held->qty_on_hand, Num::QTY);

        return ['row' => $row, 'orders' => $out, 'without' => $without, 'dearest' => $made->count() > 1 ? $made->last() : null, 'cheapest' => $made->count() > 1 ? $made->first() : null,
            'store' => $qty > 0 ? Num::mulDiv((int) $held->value_paisa, 1000, $qty) : null, 'sell' => $sell, 'left' => $sell !== null && ($row['one'] ?? null) !== null ? $sell - $row['one'] : null];
    }

    /** One production order over all time: the keys of a row, total and one, and runs. @return array<string, mixed> */
    public static function order(Business $b, FactoryOrder $order): array
    {
        $row = collect(self::collect($b, null, null, $order)['rows'])->first() ?? self::EMPTY + ['list' => []];

        return self::whole($row + ['shared' => 0]);
    }

    /** Goods that something was made of, by name. @return Collection<int, Item> */
    public static function goods(Business $b): Collection
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', DB::table('factory_orders')->where('business_id', $b->getKey())->select('item_id'))->orderByRaw('lower(name)')->get();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $r @return array<string, mixed> with total and one */
    private static function whole(array $r): array
    {
        $total = $r['materials'] + $r['waste'] + $r['wages'] + $r['open'] + $r['others'] + $r['shared'];

        return $r + ['total' => $total, 'one' => $r['good'] > 0 ? Num::mulDiv($total, 1000, $r['good']) : null, 'one_materials' => $r['good'] > 0 ? Num::mulDiv($r['materials'], 1000, $r['good']) : null];
    }

    /**
     * Rows by production order (order_id null: work that names only the product), and what names neither.
     *
     * @return array{rows: array<string, array<string, mixed>>, common: array<string, mixed>, elsewhere: int}
     */
    private static function collect(Business $b, ?string $from, ?string $to, ?FactoryOrder $only = null): array
    {
        $id = (string) $b->getKey();
        $days = fn ($q, string $column) => $q->when($from, fn ($q) => $q->where($column, '>=', $from))->when($to, fn ($q) => $q->where($column, '<=', $to));
        $orders = DB::table('factory_orders')->where('business_id', $id)->when($only, fn ($q) => $q->where('id', $only->getKey()))->get(['id', 'operation_id', 'item_id']);
        $byOperation = $orders->keyBy(fn ($o) => (string) $o->operation_id);
        $items = $orders->pluck('item_id', 'id');
        $rows = [];
        $at = function (?string $order, string $item) use (&$rows): string {
            $rows[$key = $order ?? 'item:'.$item] ??= ['order_id' => $order, 'item_id' => $item, 'list' => []] + self::EMPTY;

            return $key;
        };

        // What was made, and the worth of what went into it.
        $runs = $days(FactoryRun::query()->withoutGlobalScope('business')->where('business_id', $id)->where('state', FactoryRun::DONE)->when($only, fn ($q) => $q->where('order_id', $only->getKey())), 'day')->orderBy('day')->orderBy('created_at')->orderBy('id')->get();
        $of = [];

        foreach ($runs as $r) {
            $key = $at((string) $r->order_id, (string) $items[(string) $r->order_id]);
            $rows[$key]['good'] += $r->goodMilli();
            $rows[$key]['spoilt'] += $r->spoiltMilli();
            $rows[$key]['runs']++;
            $rows[$key]['list'][(string) $r->getKey()] = ['day' => $r->day, 'good' => $r->goodMilli(), 'spoilt' => $r->spoiltMilli(), 'materials' => 0, 'waste' => 0, 'one' => null];
            $of[(string) $r->getKey()] = $key;
        }

        foreach (FactoryFigures::lines($runs->modelKeys()) as $l) {
            if ($l->part === 'made' || $l->part === 'waste') {
                $k = $l->part === 'made' ? 'materials' : 'waste';
                $rows[$of[$l->run_id]][$k] += (int) $l->paisa;
                $rows[$of[$l->run_id]]['list'][$l->run_id][$k] += (int) $l->paisa;
            }
        }

        foreach ($rows as $key => $r) {
            foreach ($r['list'] as $run => $x) {
                $rows[$key]['list'][$run]['one'] = $x['good'] > 0 ? Num::mulDiv($x['materials'], 1000, $x['good']) : null;
            }
        }

        $common = ['wages' => 0, 'open' => 0, 'unrated' => 0, 'hand' => 0, 'others' => 0, 'kinds' => []];

        // Work of the makers by its day; without a salary that is paid elsewhere, and not from before the reckoning begins, as Entries::byOperation has it.
        $entries = $days(WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $id)->where('trade', Trades::FACTORY)->when($only, fn ($q) => $q->where('operation_id', $only->operation_id)), 'day')->toBase()->get(['party_id', 'operation_id', 'item_id', 'day', 'amount_paisa', 'run_id']);
        $since = People::settings($b, Trades::FACTORY)['since'];
        $salary = $entries->isEmpty() ? [] : People::paidInHr($b, Trades::FACTORY, $entries->whereNull('run_id')->pluck('party_id')->map(strval(...))->unique()->values()->all());

        foreach ($entries as $e) {
            if ($e->run_id === null && (($since !== null && $e->day < $since) || in_array((string) $e->party_id, $salary, true))) {
                continue;
            }

            $order = $byOperation->get((string) $e->operation_id);
            $k = $e->run_id === null ? 'open' : 'wages';
            $target = &$common;

            if ($order !== null || ($e->operation_id === null && $e->item_id !== null)) {
                $target = &$rows[$at($order === null ? null : (string) $order->id, (string) ($order->item_id ?? $e->item_id))];
            }

            $target[$k] += (int) $e->amount_paisa;
            $target['unrated'] += $e->amount_paisa === null ? 1 : 0;
            unset($target);
        }

        // More or less by hand, by the day of the reckoning: where its voucher put it (Reckon::parts), so what the books have on an order less the work itself.
        $runs = $days(DB::table('work_wage_runs')->where('business_id', $id)->where('trade', Trades::FACTORY)->whereNull('undone_at')->where('hand_paisa', '!=', 0), 'to_on')->get(['id', 'voucher_id']);
        $hand = [];

        foreach ($runs->isEmpty() ? [] : DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('e.voucher_id', $runs->pluck('voucher_id')->filter())->where('a.code', WageBook::COST)->when($only, fn ($q) => $q->where('l.operation_id', $only->operation_id))
            ->groupBy('l.operation_id')->selectRaw('l.operation_id, sum(l.debit - l.credit) as paisa')->get() as $l) {
            $hand[(string) $l->operation_id] = (int) $l->paisa;
        }

        foreach ($runs->isEmpty() ? [] : DB::table('work_wage_lines')->whereIn('run_id', $runs->pluck('id'))->where('kind', '!=', WorkWageLine::HAND)->when($only, fn ($q) => $q->where('operation_id', $only->operation_id))
            ->groupBy('operation_id')->selectRaw('operation_id, sum(amount_paisa) as paisa')->get() as $l) {
            $hand[(string) $l->operation_id] = ($hand[(string) $l->operation_id] ?? 0) - (int) $l->paisa;
        }

        foreach (array_filter($hand) as $operation => $paisa) {
            $order = $byOperation->get((string) $operation);
            $order === null ? $common['hand'] += $paisa : $rows[$at((string) $order->id, (string) $order->item_id)]['wages'] += $paisa;
        }

        // Other costs, from the ledger. What was sold and what was spoilt are no headings of costs; the makers' wages were read above.
        $wage = Trades::get(Trades::FACTORY)['wage'];
        $costs = $days(DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id'), 'l.entry_date')
            ->where('l.business_id', $id)->where('a.account_type', 'expense')->where('a.is_category', true)->where('l.is_closing', false)->whereNotIn('a.code', ['5010', '5230'])->where(fn ($q) => $q->whereNull('v.voucher_type')->orWhere('v.voucher_type', '!=', $wage))->when($only, fn ($q) => $q->where('l.operation_id', $only->operation_id))
            ->selectRaw("l.operation_id, v.meta->'factory_cost'->>'kind' as kind, sum(l.debit - l.credit) as paisa")->groupByRaw('1, 2')->get();
        $elsewhere = 0;

        foreach ($costs as $c) {
            $order = $byOperation->get((string) $c->operation_id);

            if ($order !== null) {
                $rows[$at((string) $order->id, (string) $order->item_id)]['others'] += (int) $c->paisa;
            } elseif ($c->kind !== null && $c->operation_id === null) {
                $common['others'] += (int) $c->paisa;
                $common['kinds'][$c->kind] = ($common['kinds'][$c->kind] ?? 0) + (int) $c->paisa;
            } else {
                $elsewhere += (int) $c->paisa;
            }
        }

        // A cost that was written and taken back leaves nothing to show.
        $common['kinds'] = array_filter($common['kinds']);
        $rows = array_filter($rows, fn (array $r) => array_filter(array_intersect_key($r, self::EMPTY)) !== []);

        return ['rows' => $rows, 'common' => $common, 'elsewhere' => $elsewhere];
    }
}
