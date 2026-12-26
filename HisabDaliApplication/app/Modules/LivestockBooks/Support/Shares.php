<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Business;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Facades\DB;

/**
 * M30.02 Milk or eggs of several animals sold together: the price is shared
 * by what was written down for each that day (litres, good eggs). Whole
 * paisa; the largest share takes the rest. Nothing written down that day:
 * nothing is shared. With $from, what was written from that day on (eggs of
 * several days sold at once, batch 35). Milk that was kept apart after a
 * medicine takes no part (KeptMilk, batch 36). Reads only. Added by hand (batch 25).
 */
final class Shares
{
    /** Most animals and batches one sale is shared over (a voucher holds 499 lines); with more it is not shared. */
    public const MOST = 400;

    /**
     * @param  list<string>  $apart  animals whose milk is being kept apart by this very sale
     * @return list<array{asset_id: string, operation_id: ?string, name: string, paisa: int}>
     */
    public static function of(Business $business, string $what, string $day, int $total, ?string $from = null, array $apart = []): array
    {
        if (! in_array($what, ['milk', 'eggs'], true) || $total <= 0) {
            return [];
        }

        $qty = $what === 'milk' ? 'sum(r.qty - '.KeptMilk::LITRES.')' : 'sum(r.qty)';
        $rows = DB::table('livestock_records as r')->join('livestock_units as u', 'u.id', '=', 'r.livestock_unit_id')->join('assets as s', 's.id', '=', 'u.asset_id')
            ->leftJoin('livestock_batches as b', 'b.id', '=', 'r.livestock_batch_id')->leftJoin('operations as o', 'o.id', '=', 'b.operation_id')
            ->where('r.business_id', $business->getKey())->whereNull('r.cancelled_at')->where('r.kind', $what)->when($from !== null && $from < $day, fn ($q) => $q->whereBetween('r.done_on', [$from, $day]), fn ($q) => $q->where('r.done_on', $day))->where('r.qty', '>', 0)->when($apart !== [], fn ($q) => $q->whereNotIn('r.livestock_unit_id', $apart))
            ->groupBy('u.asset_id', 's.name', 's.code', 'b.operation_id', 'o.title')->havingRaw($qty.' > 0')->orderByRaw($qty.' desc, s.code')
            ->selectRaw('u.asset_id, b.operation_id, s.name, s.code, o.title, '.$qty.' as qty')->get();
        if ($rows->count() > self::MOST) {
            return [];
        }

        $sum = $rows->sum(fn ($r) => Num::parse((string) $r->qty, Num::QTY));
        $out = [];
        $left = $total;

        foreach ($rows->reverse() as $i => $row) {
            // The largest comes last and takes what is left.
            $paisa = $i === 0 ? $left : min($left, Num::mulDiv($total, Num::parse((string) $row->qty, Num::QTY), $sum));
            $left -= $paisa;
            $paisa <= 0 || $out[] = ['asset_id' => (string) $row->asset_id, 'operation_id' => $row->operation_id === null ? null : (string) $row->operation_id, 'name' => $row->operation_id === null ? $row->name.' · '.$row->code : $row->name.': '.$row->title, 'paisa' => $paisa];
        }

        return array_reverse($out);
    }
}
