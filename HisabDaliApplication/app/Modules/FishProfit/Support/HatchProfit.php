<?php

namespace App\Modules\FishProfit\Support;

use App\Models\Business;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Hatchery\Support\HatchFigures;
use App\Modules\Hatchery\Support\Rounds;
use Illuminate\Support\Facades\DB;

/** M85.06 What each round of the hatchery cost and brought in, out of the books, with spawn and fry not sold yet and what he said the fry in his own ponds were worth (a word, in no sum). Reads only. Added by hand (batch 48). */
final class HatchProfit
{
    /** @return list<array{run: HatchRun, cost: int, income: int, left: int, spawn_left: int, fry_left: int, pond: int, worth: int}> the newest first */
    public static function of(Business $business): array
    {
        $runs = Rounds::query($business)->where('state', '<>', HatchRun::CANCELLED)->with('operation')->orderByDesc('day')->orderByDesc('created_at')->get();
        $ids = $runs->map(fn (HatchRun $r) => (string) $r->getKey())->all();
        $made = HatchFigures::made($ids);
        $money = HatchFigures::money($runs->mapWithKeys(fn (HatchRun $r) => [(string) $r->getKey() => (string) $r->operation_id])->all());
        $ponds = $ids === [] ? collect() : DB::table('hatch_moves as m')->join('hatch_lots as l', 'l.id', '=', 'm.hatch_lot_id')->whereIn('l.hatch_run_id', $ids)->whereNull('m.undone_at')->where('m.kind', 'own_pond')->groupBy('l.hatch_run_id')
            ->selectRaw('l.hatch_run_id as id, abs(sum(m.qty))::bigint as pieces, coalesce(sum(m.worth_paisa), 0)::bigint as worth')->get()->keyBy('id');

        return $runs->map(function (HatchRun $r) use ($made, $money, $ponds) {
            $id = (string) $r->getKey();

            return ['run' => $r, 'cost' => $money[$id]['cost'], 'income' => $money[$id]['income'], 'left' => $money[$id]['income'] - $money[$id]['cost'], 'spawn_left' => max(0, $made[$id]['spawn_left'] ?? 0), 'fry_left' => max(0, $made[$id]['fry_left'] ?? 0),
                'pond' => (int) ($ponds[$id]->pieces ?? 0), 'worth' => (int) ($ponds[$id]->worth ?? 0)];
        })->all();
    }
}
