<?php

namespace App\Modules\MillRuns\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoreReports\Support\StockReport;
use App\Modules\MillRuns\Models\MillGood;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Facades\DB;

/**
 * M61.01 What was bought, dried and milled, summed. Every kilo and paisa is
 * read from the lines of the vouchers that stand; a run or purchase taken back
 * is in no sum. Reads only. Added by hand (batch 37).
 */
final class MillFigures
{
    /** What comes out of the mill, in the order of the report. */
    public const OUT = ['rice', 'broken', 'bran', 'husk', 'other'];

    /** Paddy that went into the mill and rice that came out, in thousandths of a kilo; a run taken back does not count. @return array{paddy: int, rice: int} */
    public static function milled(Business $b, string $from, string $to): array
    {
        $sum = ['paddy' => 0, 'rice' => 0];

        foreach (self::lines($b, $from, $to, MillRun::MILL) as $r) {
            $r->side === MillRunType::OUT ? $sum['paddy'] += Num::parse((string) $r->kg, Num::QTY) : ($r->mill_kind === 'rice' ? $sum['rice'] += Num::parse((string) $r->kg, Num::QTY) : null);
        }

        return $sum;
    }

    /**
     * What came out of runs, for a list or a page.
     *
     * @param  list<string>  $runIds
     * @return array<string, array{in: int, cost: int, out: int, lines: list<array{item: string, name: string, kind: string, qty: int, value: int, kilo: ?int}>}> by run id
     */
    public static function outs(array $runIds): array
    {
        if ($runIds === []) {
            return [];
        }

        $out = [];

        foreach (DB::table('voucher_lines as l')->join('mill_runs as r', 'r.voucher_id', '=', 'l.voucher_id')->whereIn('r.id', $runIds)->orderBy('l.line_no')->selectRaw("r.id, l.item_id, l.description, l.qty_base, l.amount_paisa, l.meta->>'side' as side, l.meta->>'mill_kind' as mill_kind, l.meta->>'kilo_paisa' as kilo")->get() as $l) {
            $o = &$out[(string) $l->id];
            $o ??= ['in' => 0, 'cost' => 0, 'out' => 0, 'lines' => []];
            $qty = Num::parse((string) $l->qty_base, Num::QTY);

            if ($l->side === MillRunType::OUT) {
                $o['in'] += $qty;
                $o['cost'] += (int) $l->amount_paisa;
            } else {
                $o['out'] += $qty;
                $o['lines'][] = ['item' => (string) $l->item_id, 'name' => (string) $l->description, 'kind' => (string) $l->mill_kind, 'qty' => $qty, 'value' => (int) $l->amount_paisa, 'kilo' => $l->kilo === null ? null : (int) $l->kilo];
            }
            unset($o);
        }

        return $out;
    }

    /** Percent of rice in his own earlier runs of the same paddy, weighed by quantity; null without an earlier one. @return array{n: int, pct: ?float} */
    public static function ownAverage(Business $b, MillRun $run): array
    {
        $ids = Runs::query($b)->where('state', MillRun::DONE)->where('kind', MillRun::MILL)->where('item_id', $run->item_id)->whereKeyNot($run->getKey())
            ->where(fn ($q) => $q->where('day', '<', $run->day->toDateString())->orWhere(fn ($w) => $w->where('day', $run->day->toDateString())->where('created_at', '<', $run->created_at)))
            ->orderByDesc('day')->orderByDesc('created_at')->limit((int) MillSettings::get('average_of'))->pluck('id')->all();
        $in = $rice = 0;

        foreach (self::outs($ids) as $o) {
            $in += $o['in'];
            $rice += array_sum(array_column(array_filter($o['lines'], fn (array $l) => $l['kind'] === 'rice'), 'qty'));
        }

        return ['n' => count($ids), 'pct' => Kilos::pct($rice, $in)];
    }

    /**
     * "ধান থেকে চাল": the whole report. Kilos in thousandths, money in paisa.
     *
     * @return array{bought: array{kg: int, price: int, charges: int}, back: array{kg: int, price: int}, dry: array{in: int, out: int}, mill: array<string, int>, out: array<string, array{kg: int, value: int}>, paddies: array<string, array<string, mixed>>, stock: list<array{name: string, kind: string, kg: int, value: int}>, any: bool}
     */
    public static function report(Business $b, string $from, string $to): array
    {
        $goods = MillGoods::query($b)->get()->keyBy(fn (MillGood $g) => (string) $g->item_id);
        $kinds = MillGoods::kinds($b);
        $names = DB::table('items')->whereIn('id', array_keys($kinds))->pluck('name', 'id')->all();
        $none = ['name' => '', 'bought' => 0, 'price' => 0, 'dry_in' => 0, 'dry_out' => 0, 'milled' => 0, 'rice' => 0, 'out' => 0];
        $paddies = [];
        $row = function (string $item) use (&$paddies, $none, $goods, $names) {
            $paddies[$item] ??= ['name' => $goods->has($item) ? $goods[$item]->label() : (string) ($names[$item] ?? '')] + $none;
        };
        $bought = ['kg' => 0, 'price' => 0, 'charges' => 0];
        $back = ['kg' => 0, 'price' => 0];

        foreach (VoucherLine::query()->withoutGlobalScope('business')->join('vouchers as v', 'v.id', '=', 'voucher_lines.voucher_id')->where('v.business_id', $b->getKey())->whereIn('v.voucher_type', ['purchase', 'purchase_return'])->where('v.status', Voucher::POSTED)->whereBetween('v.voucher_date', [$from, $to])
            ->where('voucher_lines.line_kind', VoucherLine::ITEM)->whereIn('voucher_lines.item_id', array_keys(array_intersect($kinds, MillGood::PADDY)))->get(['voucher_lines.item_id', 'voucher_lines.qty_base', 'voucher_lines.amount_paisa', 'voucher_lines.discount_paisa', 'voucher_lines.meta', 'v.voucher_type']) as $l) {
            $row((string) $l->item_id);
            $kg = Num::parse((string) $l->qty_base, Num::QTY);

            if ($l->voucher_type === 'purchase') {
                $bought['kg'] += $kg;
                $bought['price'] += $l->netPaisa();
                $bought['charges'] += (int) data_get($l->meta, 'charge_share_paisa', 0);
                $paddies[$l->item_id]['bought'] += $kg;
                $paddies[$l->item_id]['price'] += $l->netPaisa();
            } else {
                $back['kg'] += $kg;
                $back['price'] += $l->netPaisa();
            }
        }

        $dry = ['in' => 0, 'out' => 0];
        $mill = ['in' => 0, 'cost' => 0, 'out' => 0];
        $out = array_fill_keys(self::OUT, ['kg' => 0, 'value' => 0]);

        foreach (self::lines($b, $from, $to) as $r) {
            $row((string) $r->paddy);
            $kg = Num::parse((string) $r->kg, Num::QTY);
            $p = &$paddies[$r->paddy];

            if ($r->kind === MillRun::DRY) {
                $side = $r->side === MillRunType::OUT ? 'in' : 'out';
                $dry[$side] += $kg;
                $p['dry_'.$side] += $kg;
            } elseif ($r->side === MillRunType::OUT) {
                $mill['in'] += $kg;
                $mill['cost'] += (int) $r->paisa;
                $p['milled'] += $kg;
            } else {
                $k = isset($out[$r->mill_kind]) ? $r->mill_kind : 'other';
                $mill['out'] += $kg;
                $p['out'] += $kg;
                $out[$k]['kg'] += $kg;
                $out[$k]['value'] += (int) $r->paisa;
                $k === 'rice' && $p['rice'] += $kg;
            }
            unset($p);
        }

        $held = StockReport::items($b, $to);
        $stock = $goods->filter(fn (MillGood $g) => isset($held[(string) $g->item_id]))->map(fn (MillGood $g) => ['name' => $g->label(), 'kind' => $g->kind, 'kg' => $held[(string) $g->item_id]['qty'], 'value' => $held[(string) $g->item_id]['value']])->values()->all();
        uasort($paddies, fn (array $a, array $c) => strcmp($a['name'], $c['name']));

        return ['bought' => $bought, 'back' => $back, 'dry' => $dry, 'mill' => $mill, 'out' => $out, 'paddies' => $paddies, 'stock' => $stock, 'any' => $paddies !== [] || $stock !== []];
    }

    /** Sums of runs that stand: by paddy, kind of run, side and kind of goods. @return list<object{paddy: string, kind: string, side: string, mill_kind: ?string, kg: string, paisa: int}> */
    private static function lines(Business $b, string $from, string $to, ?string $kind = null): array
    {
        return DB::table('mill_runs as r')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->where('r.business_id', $b->getKey())->where('r.state', MillRun::DONE)->where('v.status', Voucher::POSTED)->whereBetween('v.voucher_date', [$from, $to])
            ->when($kind !== null, fn ($q) => $q->where('r.kind', $kind))->groupByRaw("r.item_id, r.kind, l.meta->>'side', l.meta->>'mill_kind'")
            ->selectRaw("r.item_id as paddy, r.kind, l.meta->>'side' as side, l.meta->>'mill_kind' as mill_kind, sum(l.qty_base) as kg, sum(l.amount_paisa) as paisa")->get()->all();
    }
}
