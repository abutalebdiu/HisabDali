<?php

namespace App\Modules\FactoryOrders\Support;

use App\Models\Business;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M70.02 Figures of production, read from the runs that stand and from the
 * lines of their vouchers and papers of waste; nothing is stored. Quantities
 * are thousandths of the item's own unit, sums are paisa. Added by hand (batch
 * 41).
 */
final class FactoryFigures
{
    /**
     * One order: what was made, what was used of each material beside what the
     * list says for as many pieces (good and spoilt), and what it is worth.
     *
     * @return array{good: int, spoilt: int, left: int, over: int, reasons: array<string, int>, materials: list<array{item: Item, plan: ?int, by_list: ?int, used: int, diff: ?int, pct: ?float, paisa: int}>, in: int, made: int, leftover: int, waste: int, spoilt_share: int, leftovers: list<array{item: Item, qty: int, paisa: int}>, runs: array<string, array{in: int, made: int, leftover: int, waste: int, spoilt_share: int}>} in: worth of all materials; made: of the good pieces; waste: of runs without a good piece; spoilt_share: what of "made" went into spoilt pieces
     */
    public static function order(FactoryOrder $order): array
    {
        $runs = $order->runs->filter(fn (FactoryRun $r) => $r->isDone())->values();
        $rows = self::lines($runs->modelKeys());
        [$good, $spoilt] = [$runs->sum(fn (FactoryRun $r) => $r->goodMilli()), $runs->sum(fn (FactoryRun $r) => $r->spoiltMilli())];
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', $rows->pluck('item_id')->unique()->all())->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $all = $order->milli();
        $materials = $leftovers = $each = $reasons = [];

        foreach ($order->lines as $l) {
            $materials[(string) $l->item_id] = ['item' => $l->item, 'plan' => $l->base(), 'by_list' => Num::mulDiv($l->base(), $good + $spoilt, $all), 'used' => 0, 'diff' => null, 'pct' => null, 'paisa' => 0];
        }

        foreach ($runs as $r) {
            $each[(string) $r->getKey()] = ['in' => 0, 'made' => 0, 'leftover' => 0, 'waste' => 0, 'spoilt_share' => 0];
            $r->spoilt_reason !== null && $reasons[$r->spoilt_reason] = ($reasons[$r->spoilt_reason] ?? 0) + $r->spoiltMilli();
        }

        foreach ($rows as $row) {
            [$id, $qty, $paisa] = [(string) $row->item_id, Num::parse((string) $row->qty, Num::QTY), (int) $row->paisa];

            if ($row->part === 'used' || $row->part === 'waste') {
                $materials[$id] ??= ['item' => $items[$id], 'plan' => null, 'by_list' => null, 'used' => 0, 'diff' => null, 'pct' => null, 'paisa' => 0];
                $materials[$id]['used'] += $qty;
                $materials[$id]['paisa'] += $paisa;
                $each[(string) $row->run_id]['in'] += $paisa;
                $row->part === 'waste' && $each[(string) $row->run_id]['waste'] += $paisa;
            } elseif ($row->part === 'left') {
                $leftovers[$id] ??= ['item' => $items[$id], 'qty' => 0, 'paisa' => 0];
                $leftovers[$id]['qty'] += $qty;
                $leftovers[$id]['paisa'] += $paisa;
                $each[(string) $row->run_id]['leftover'] += $paisa;
            } else {
                $each[(string) $row->run_id]['made'] += $paisa;
            }
        }

        foreach ($runs as $r) {
            $x = &$each[(string) $r->getKey()];
            $x['spoilt_share'] = $r->goodMilli() > 0 && $r->spoiltMilli() > 0 ? Num::mulDiv($x['made'], $r->spoiltMilli(), $r->goodMilli() + $r->spoiltMilli()) : 0;
            unset($x);
        }

        foreach ($materials as $id => $m) {
            if ($m['by_list'] !== null && $runs->isNotEmpty()) {
                $materials[$id]['diff'] = $m['used'] - $m['by_list'];
                $materials[$id]['pct'] = $m['by_list'] > 0 ? round(($m['used'] - $m['by_list']) * 100 / $m['by_list'], 1) : null;
            }
        }

        $sum = fn (string $k) => array_sum(array_column($each, $k));

        return ['good' => $good, 'spoilt' => $spoilt, 'left' => max(0, $all - $good), 'over' => max(0, $good - $all), 'reasons' => $reasons, 'materials' => array_values($materials), 'in' => $sum('in'), 'made' => $sum('made'), 'leftover' => $sum('leftover'), 'waste' => $sum('waste'), 'spoilt_share' => $sum('spoilt_share'), 'leftovers' => array_values($leftovers), 'runs' => $each];
    }

    /**
     * What is still needed for these open orders together, by material, beside
     * what is in all stores.
     *
     * @param  Collection<int, FactoryOrder>  $orders  with lines.item
     * @return list<array{item: Item, need: int, have: int, short: int, orders: int}>
     */
    public static function needs(Collection $orders): array
    {
        $made = Orders::madeOf($orders->modelKeys());
        $out = [];

        foreach ($orders as $o) {
            $left = $o->milli() - ($made[(string) $o->getKey()]['good'] ?? 0);

            if ($left <= 0) {
                continue;
            }

            foreach (Orders::materials($o, $left) as $l) {
                $id = (string) $l['item']->getKey();
                $out[$id] ??= ['item' => $l['item'], 'need' => 0, 'have' => max(0, Num::parse((string) $l['item']->stockQty(), Num::QTY)), 'short' => 0, 'orders' => 0];
                $out[$id]['need'] += $l['base'];
                $out[$id]['orders']++;
            }
        }

        $out = array_map(fn (array $m) => ['short' => max(0, $m['need'] - $m['have'])] + $m, $out);
        usort($out, fn (array $x, array $y) => [$y['short'] > 0, $x['item']->name] <=> [$x['short'] > 0, $y['item']->name]);

        return $out;
    }

    /**
     * Some days by product: planned in orders that begin in them, made and
     * spoilt in them; and the materials that were used.
     *
     * @return array{products: list<array{item: Item, planned: int, good: int, spoilt: int, pct: ?float, runs: int, made: int, waste: int, spoilt_share: int}>, materials: list<array{item: Item, used: int, paisa: int}>, leftovers: list<array{item: Item, qty: int, paisa: int}>, in: int, made: int, leftover: int, waste: int}
     */
    public static function report(Business $b, ReportPeriod $p): array
    {
        $days = [$p->from->toDateString(), $p->to->toDateString()];
        $runs = FactoryRun::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', FactoryRun::DONE)->whereBetween('day', $days)->get();
        $planned = Orders::query($b)->where('state', '!=', FactoryOrder::CANCELLED)->whereBetween('start_on', $days)->groupBy('item_id')->selectRaw('item_id, sum(qty) as qty')->toBase()->pluck('qty', 'item_id');
        $rows = self::lines($runs->modelKeys());
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', [...$rows->pluck('item_id'), ...$runs->pluck('item_id'), ...$planned->keys()])->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $worth = $products = $materials = $leftovers = [];
        $sums = ['in' => 0, 'made' => 0, 'leftover' => 0, 'waste' => 0];

        foreach ($rows as $row) {
            [$id, $qty, $paisa] = [(string) $row->item_id, Num::parse((string) $row->qty, Num::QTY), (int) $row->paisa];
            $run = (string) $row->run_id;

            if ($row->part === 'used' || $row->part === 'waste') {
                $materials[$id] ??= ['item' => $items[$id], 'used' => 0, 'paisa' => 0];
                $materials[$id]['used'] += $qty;
                $materials[$id]['paisa'] += $paisa;
                $sums['in'] += $paisa;
                $row->part === 'waste' && [$sums['waste'], $worth[$run]['waste']] = [$sums['waste'] + $paisa, ($worth[$run]['waste'] ?? 0) + $paisa];
            } elseif ($row->part === 'left') {
                $leftovers[$id] ??= ['item' => $items[$id], 'qty' => 0, 'paisa' => 0];
                $leftovers[$id]['qty'] += $qty;
                $leftovers[$id]['paisa'] += $paisa;
                $sums['leftover'] += $paisa;
            } else {
                $worth[$run]['made'] = ($worth[$run]['made'] ?? 0) + $paisa;
                $sums['made'] += $paisa;
            }
        }

        $new = fn (string $id) => ['item' => $items[$id], 'planned' => Num::parse((string) ($planned[$id] ?? '0'), Num::QTY), 'good' => 0, 'spoilt' => 0, 'pct' => null, 'runs' => 0, 'made' => 0, 'waste' => 0, 'spoilt_share' => 0];

        foreach ($planned as $id => $qty) {
            $products[(string) $id] = $new((string) $id);
        }

        foreach ($runs as $r) {
            $id = (string) $r->item_id;
            $x = $worth[(string) $r->getKey()] ?? [];
            $row = $products[$id] ?? $new($id);
            $row['good'] += $r->goodMilli();
            $row['spoilt'] += $r->spoiltMilli();
            $row['runs']++;
            $row['made'] += $x['made'] ?? 0;
            $row['waste'] += $x['waste'] ?? 0;
            $row['spoilt_share'] += $r->goodMilli() > 0 ? Num::mulDiv($x['made'] ?? 0, $r->spoiltMilli(), $r->goodMilli() + $r->spoiltMilli()) : 0;
            $products[$id] = $row;
        }

        foreach ($products as $id => $r) {
            $products[$id]['pct'] = $r['good'] + $r['spoilt'] > 0 ? round($r['spoilt'] * 100 / ($r['good'] + $r['spoilt']), 1) : null;
        }

        $byName = function (array $rows): array {
            usort($rows, fn (array $x, array $y) => strcmp((string) $x['item']->name, (string) $y['item']->name));

            return $rows;
        };

        return ['products' => $byName($products), 'materials' => $byName($materials), 'leftovers' => $byName($leftovers)] + $sums;
    }

    /**
     * What went in and came out of these runs: run_id, item_id, part (used,
     * waste, made, left), qty (own unit) and paisa. FactoryCosts\Support\ProductCosts reads it too (batch 42).
     *
     * @param  list<string>  $runIds
     * @return Collection<int, \stdClass>
     */
    public static function lines(array $runIds): Collection
    {
        if ($runIds === []) {
            return collect();
        }

        $vouchers = DB::table('factory_runs as r')->join('voucher_lines as l', 'l.voucher_id', '=', 'r.voucher_id')->whereIn('r.id', $runIds)
            ->selectRaw("r.id as run_id, l.item_id, case when l.meta->>'side' = 'out' then 'used' when l.meta->>'left' = 'true' then 'left' else 'made' end as part, l.qty_base as qty, l.amount_paisa as paisa")->orderBy('r.id')->orderBy('l.id')->get();
        $wastes = DB::table('factory_run_wastes as w')->join('stock_entries as e', 'e.id', '=', 'w.stock_entry_id')->join('stock_entry_lines as l', 'l.stock_entry_id', '=', 'e.id')->whereIn('w.run_id', $runIds)->where('e.status', 'posted')
            ->selectRaw("w.run_id, l.item_id, 'waste' as part, l.qty_base as qty, e.total_paisa as paisa")->orderBy('w.run_id')->orderBy('l.id')->get();

        return $vouchers->concat($wastes);
    }
}
