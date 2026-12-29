<?php

namespace App\Modules\FactoryBuyers\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BakeOrders\Support\OrderBook;
use App\Modules\FactoryBuyers\Models\FactoryBuyerMove;
use App\Modules\FactoryBuyers\Models\FactoryBuyerOrder;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M70.05 What of the orders of buyers is delivered, in the store, being made
 * and still to make, and what was paid and is left: worked out from orders,
 * bills, money, production and stock each time; nothing is stored. Money and
 * lines are read by BakeOrders\Support\OrderBook. Quantities are thousandths of
 * the base unit, sums paisa.
 *
 * A piece in the store is promised once: the order that is needed first takes
 * it first. Added by hand (batch 42).
 */
final class BuyerBook
{
    public const OPEN = 'open';

    public const LATE = 'late';

    public const DONE = 'done';

    public const OFF = 'off';

    public const TABS = [self::OPEN, self::LATE, self::DONE, self::OFF];

    public const BY = ['buyer', 'product', 'month'];

    /** @param Builder<FactoryBuyerOrder> $q */
    public static function only(Builder $q, string $tab): Builder
    {
        $of = fn (array $states) => fn ($w) => $w->select('id')->from('quotations')->whereIn('status', $states);
        $open = fn (Builder $q) => $q->whereNull('factory_buyer_orders.ended_on')->whereIn('factory_buyer_orders.quotation_id', $of([Quotation::ORDERED, Quotation::PART_INVOICED]));

        return match ($tab) {
            self::OPEN => $open($q),
            self::LATE => $open($q)->where('factory_buyer_orders.needed_on', '<', BuyerSettings::today()),
            self::DONE => $q->whereIn('factory_buyer_orders.quotation_id', $of([Quotation::INVOICED])),
            default => $q->where(fn ($w) => $w->whereNotNull('factory_buyer_orders.ended_on')->orWhereIn('factory_buyer_orders.quotation_id', $of([Quotation::CANCELLED])))->whereNotIn('factory_buyer_orders.quotation_id', $of([Quotation::INVOICED])),
        };
    }

    /**
     * State and sums, as OrderBook::figures gives them; an order for which something is being made says so ("making").
     *
     * @param  Collection<int, FactoryBuyerOrder>  $orders  with quotation
     * @return array<string, array<string, mixed>> by order id
     */
    public static function figures(Business $b, Collection $orders): array
    {
        $out = OrderBook::figures($b, $orders);
        $making = $orders->isEmpty() ? [] : DB::table('factory_buyer_makes as m')->join('factory_orders as f', 'f.id', '=', 'm.order_id')->whereIn('m.buyer_order_id', $orders->map(fn (FactoryBuyerOrder $o) => (string) $o->getKey())->all())->where('f.state', '!=', FactoryOrder::CANCELLED)->distinct()->pluck('m.buyer_order_id')->map(strval(...))->all();

        foreach ($making as $id) {
            $out[$id]['state'] === 'new' && $out[$id]['state'] = 'making';
        }

        return $out;
    }

    /**
     * Lines of one order with where their pieces are.
     *
     * @return array<string, array<string, mixed>> as OrderBook::lines, and back (came back by returns), store, making, still, held (all that is in the store), makes (production orders of the line)
     */
    public static function lines(Business $b, FactoryBuyerOrder $order): array
    {
        $lines = OrderBook::lines(collect([$order]))[(string) $order->getKey()];
        $plan = self::plan($b, array_column($lines, 'item_id'));
        $back = self::back($b, [(string) $order->quotation_id]);
        $makes = DB::table('factory_buyer_makes as m')->join('factory_orders as f', 'f.id', '=', 'm.order_id')->join('operations as o', 'o.id', '=', 'f.operation_id')->where('m.buyer_order_id', $order->getKey())->orderBy('m.created_at')->orderBy('m.id')->get(['m.line_id', 'f.id', 'f.qty', 'f.state', 'o.code']);
        $made = Orders::madeOf($makes->pluck('id')->map(strval(...))->all());
        $none = ['store' => 0, 'making' => 0, 'still' => 0];

        foreach ($lines as $id => $l) {
            $lines[$id] += ($plan['lines'][$id] ?? $none) + ['back' => $back[$l['item_id']] ?? 0, 'held' => $plan['held'][$l['item_id']] ?? 0,
                'makes' => $makes->where('line_id', $id)->map(fn ($m) => ['id' => (string) $m->id, 'code' => (string) $m->code, 'state' => (string) $m->state, 'qty' => Num::parse((string) $m->qty, Num::QTY), 'good' => $made[(string) $m->id]['good'] ?? 0])->values()->all()];
        }

        return $lines;
    }

    /**
     * Who gets what, over all open orders of some goods (null: of all): first what is being made for a line itself, then what is in the store,
     * then what is made for nobody or beyond a line; the order that is needed first comes first.
     *
     * @param  list<string>|null  $itemIds
     * @return array{lines: array<string, array{store: int, making: int, still: int}>, items: array<string, array{ordered: int, given: int, left: int, store: int, making: int, short: int, orders: int, first: string}>, held: array<string, int>} lines by order line, items and held by item; store: all there is, making: all that is being made
     */
    public static function plan(Business $b, ?array $itemIds = null): array
    {
        $rows = self::only(BuyerOrders::query($b), self::OPEN)->join('quotation_lines as ql', 'ql.quotation_id', '=', 'factory_buyer_orders.quotation_id')->join('items as i', 'i.id', '=', 'ql.item_id')->where('i.item_type', '!=', 'service')
            ->when($itemIds !== null, fn ($q) => $q->whereIn('ql.item_id', array_values(array_unique($itemIds))))->orderBy('factory_buyer_orders.needed_on')->orderBy('factory_buyer_orders.created_at')->orderBy('factory_buyer_orders.id')->orderBy('ql.line_no')
            ->toBase()->get(['ql.id', 'ql.item_id', 'ql.qty', 'ql.invoiced_qty', 'factory_buyer_orders.id as order_id', 'factory_buyer_orders.needed_on']);
        $ids = $itemIds === null ? $rows->pluck('item_id')->map(strval(...))->unique()->values()->all() : array_values(array_unique($itemIds));
        $held = Goods::onHand($b, $ids);
        [$own, $pool, $lines, $items] = [[], [], [], []];
        $open = Orders::query($b)->whereIn('state', FactoryOrder::OPEN)->whereIn('item_id', $ids)->leftJoin('factory_buyer_makes as m', 'm.order_id', '=', 'factory_orders.id')->toBase()->get(['factory_orders.id', 'factory_orders.item_id', 'factory_orders.qty', 'm.line_id']);
        $made = Orders::madeOf($open->pluck('id')->map(strval(...))->all());
        $wanted = $rows->pluck('id')->map(strval(...))->flip();

        foreach ($ids as $id) {
            $items[$id] = ['ordered' => 0, 'given' => 0, 'left' => 0, 'store' => max(0, $held[$id] ?? 0), 'making' => 0, 'short' => 0, 'orders' => 0, 'first' => ''];
            $pool[$id] = 0;
        }

        foreach ($open as $o) {
            $coming = max(0, Num::parse((string) $o->qty, Num::QTY) - ($made[(string) $o->id]['good'] ?? 0));
            $items[(string) $o->item_id]['making'] += $coming;
            // For a line that is delivered or called off meanwhile: whoever needs it next.
            $o->line_id !== null && isset($wanted[(string) $o->line_id]) ? $own[(string) $o->line_id] = ($own[(string) $o->line_id] ?? 0) + $coming : $pool[(string) $o->item_id] += $coming;
        }

        $store = array_map(fn (array $i) => $i['store'], $items);
        $seen = [];

        foreach ($rows as $r) {
            [$line, $item] = [(string) $r->id, (string) $r->item_id];
            $ordered = Num::parse((string) $r->qty, Num::QTY);
            $given = Num::parse((string) $r->invoiced_qty, Num::QTY);
            $left = max(0, $ordered - $given);
            $making = min($left, $own[$line] ?? 0);
            $pool[$item] += ($own[$line] ?? 0) - $making;
            $lines[$line] = ['item' => $item, 'left' => $left, 'store' => 0, 'making' => $making, 'still' => 0];
            $x = &$items[$item];
            $x['ordered'] += $ordered;
            $x['given'] += $given;
            $x['left'] += $left;
            $x['first'] === '' && $left > 0 && $x['first'] = substr((string) $r->needed_on, 0, 10);
            $left > 0 && ! isset($seen[$item.$r->order_id]) && $x['orders']++;
            $left > 0 && $seen[$item.$r->order_id] = true;
            unset($x);
        }

        foreach ($lines as $id => $l) {
            $need = $l['left'] - $l['making'];
            $store[$l['item']] -= $lines[$id]['store'] = min($need, $store[$l['item']]);
            $need -= $lines[$id]['store'];
            $pool[$l['item']] -= $more = min($need, $pool[$l['item']]);
            $lines[$id]['making'] += $more;
            $items[$l['item']]['short'] += $lines[$id]['still'] = $need - $more;
            unset($lines[$id]['item'], $lines[$id]['left']);
        }

        return ['lines' => $lines, 'items' => $items, 'held' => $held];
    }

    /**
     * What has to be made, over all open orders by product, the shortest first.
     *
     * @return list<array{item_id: string, name: string, unit: string, own: bool, ordered: int, given: int, left: int, store: int, making: int, short: int, orders: int, first: string}>
     */
    public static function toMake(Business $b): array
    {
        $rows = array_filter(self::plan($b)['items'], fn (array $i) => $i['left'] > 0);
        $items = Goods::items($b, array_keys($rows));
        $own = BuyerGoods::own($b, array_keys($rows));
        $out = [];

        foreach ($rows as $id => $r) {
            $out[] = ['item_id' => (string) $id, 'name' => (string) $items->get($id)?->name, 'unit' => (string) $items->get($id)?->unitSymbol(), 'own' => isset($own[$id])] + $r;
        }

        usort($out, fn (array $x, array $y) => [$y['short'] > 0, $x['first'], $x['name']] <=> [$x['short'] > 0, $y['first'], $y['name']]);

        return $out;
    }

    /**
     * What is still to be delivered, by day, late ones first under their own day.
     *
     * @return list<array{day: string, late: bool, order: FactoryBuyerOrder, goods: list<array{name: string, unit: string, left: int, store: int}>}>
     */
    public static function due(Business $b): array
    {
        $orders = self::only(BuyerOrders::query($b), self::OPEN)->with('quotation.party')->orderBy('needed_on')->orderBy('created_at')->orderBy('id')->limit((int) BuyerSettings::get('due_max'))->get();
        $lines = OrderBook::lines($orders);
        $plan = $orders->isEmpty() ? [] : self::plan($b)['lines'];
        $today = BuyerSettings::today();
        $out = [];

        foreach ($orders as $o) {
            $left = array_filter($lines[(string) $o->getKey()], fn (array $l) => $l['left'] > 0);
            $out[] = ['day' => $day = $o->needed_on->toDateString(), 'late' => $day < $today, 'order' => $o, 'goods' => array_values(array_map(fn (array $l, string $id) => ['name' => $l['name'], 'unit' => $l['unit'], 'left' => $l['left'], 'store' => $plan[$id]['store'] ?? 0], $left, array_keys($left)))];
        }

        return $out;
    }

    /** @param Collection<int, FactoryBuyerMove> $moves with voucher @return array<string, array<string, int>> move id => order line id => thousandths */
    public static function given(Collection $moves): array
    {
        $links = QuotationLink::query()->withoutGlobalScope('business')->where('kind', QuotationLink::INVOICE)->whereIn('voucher_id', $moves->pluck('voucher_id')->filter())->get()->keyBy(fn (QuotationLink $l) => (string) $l->voucher_id);

        return $moves->mapWithKeys(fn (FactoryBuyerMove $m) => [(string) $m->getKey() => array_map(fn (array $l) => (int) ($l['qty'] ?? 0), (array) $links->get((string) $m->voucher_id)?->lines)])->all();
    }

    /**
     * Orders that were taken in some days, by buyer, product or month; those called off before anything went out are left out.
     *
     * @return array{rows: list<array<string, mixed>>, sum: array<string, int>} by buyer and month: name, orders, total, billed, back, paid, due, over; by product: name, unit, ordered, given, left, billed
     */
    public static function summary(Business $b, string $from, string $to, string $by): array
    {
        $rows = [];

        BuyerOrders::query($b)->with('quotation.party')->whereHas('quotation', fn ($q) => $q->withoutGlobalScope('business')->where('status', '!=', Quotation::CANCELLED)->whereBetween('ordered_on', [$from, $to]))->orderBy('created_at')->orderBy('id')
            ->chunk(500, function (Collection $orders) use ($b, $by, &$rows) {
                if ($by === 'product') {
                    self::products($orders, $rows);

                    return;
                }

                $figures = OrderBook::figures($b, $orders);

                foreach ($orders as $o) {
                    $of = $figures[(string) $o->getKey()];
                    $key = $by === 'month' ? CarbonImmutable::parse($o->quotation->ordered_on)->format('Y-m') : (string) $o->quotation->party_id;
                    $rows[$key] ??= ['name' => $by === 'month' ? $key : $o->buyer(), 'orders' => 0] + array_fill_keys(['total', 'billed', 'back', 'paid', 'due', 'over'], 0);
                    $rows[$key]['orders']++;

                    foreach (['total', 'billed', 'back', 'paid', 'due', 'over'] as $k) {
                        $rows[$key][$k] += $of[$k];
                    }
                }
            });

        match ($by) {
            'month' => ksort($rows),
            'buyer' => uasort($rows, fn (array $x, array $y) => [$y['due'], $y['total'], $x['name']] <=> [$x['due'], $x['total'], $y['name']]),
            default => uasort($rows, fn (array $x, array $y) => [$y['billed'], $x['name']] <=> [$x['billed'], $y['name']]),
        };
        $rows = array_values($rows);
        $keys = $by === 'product' ? ['billed'] : ['orders', 'total', 'billed', 'back', 'paid', 'due', 'over'];

        return ['rows' => $rows, 'sum' => array_combine($keys, array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), $keys))];
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<int, FactoryBuyerOrder> $orders @param array<string, array<string, mixed>> $rows */
    private static function products(Collection $orders, array &$rows): void
    {
        $billed = DB::table('quotation_links as k')->join('vouchers as v', 'v.id', '=', 'k.voucher_id')->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->whereIn('k.quotation_id', $orders->pluck('quotation_id'))->where('k.kind', QuotationLink::INVOICE)->where('v.status', Voucher::POSTED)->whereNotNull('l.item_id')
            ->groupBy('l.item_id')->selectRaw('l.item_id, sum(l.amount_paisa - l.discount_paisa) as n')->pluck('n', 'item_id');

        foreach (OrderBook::lines($orders) as $id => $lines) {
            // Of an order whose rest was called off only what went out counts.
            $ended = $orders->first(fn (FactoryBuyerOrder $o) => (string) $o->getKey() === $id)?->ended_on !== null;

            foreach ($lines as $l) {
                $x = $rows[$l['item_id']] ?? ['name' => $l['name'], 'unit' => $l['unit'], 'ordered' => 0, 'given' => 0, 'left' => 0, 'billed' => 0];
                $x['ordered'] += $ended ? $l['given'] : $l['ordered'];
                $x['given'] += $l['given'];
                $x['left'] += $ended ? 0 : $l['left'];
                $rows[$l['item_id']] = $x;
            }
        }

        foreach ($billed as $item => $n) {
            isset($rows[(string) $item]) && $rows[(string) $item]['billed'] += (int) $n;
        }
    }

    /** What came back of the bills of these orders, by item. @param list<string> $quotationIds @return array<string, int> */
    private static function back(Business $b, array $quotationIds): array
    {
        return DB::table('quotation_links as k')->join('vouchers as r', 'r.ref_voucher_id', '=', 'k.voucher_id')->join('voucher_lines as l', 'l.voucher_id', '=', 'r.id')->where('r.business_id', $b->getKey())->where('r.voucher_type', 'sale_return')->where('r.status', Voucher::POSTED)
            ->where('k.kind', QuotationLink::INVOICE)->whereIn('k.quotation_id', $quotationIds)->whereNotNull('l.item_id')->groupBy('l.item_id')->selectRaw('l.item_id, sum(l.qty_base) as n')->pluck('n', 'item_id')->map(fn ($n) => Num::parse((string) $n, Num::QTY))->all();
    }
}
