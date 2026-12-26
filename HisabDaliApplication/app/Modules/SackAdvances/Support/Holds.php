<?php

namespace App\Modules\SackAdvances\Support;

use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\Parties\Models\Party;
use App\Modules\SackAdvances\Models\SackAdvance;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M61.04 Which sacks of a lot are held for a lender now: those that stand for
 * an advance that was not taken back, less those the lender let go. Asked by
 * LotDesk and OutDesk behind the lock of the lot before sacks go out; that
 * the lender's papers ended or were shut changes nothing for sacks held
 * before. Added by hand (batch 37).
 */
final class Holds
{
    /** Sacks of this lot that may not go out now. */
    public static function on(ColdLot $lot): int
    {
        return self::many([(string) $lot->getKey()])[(string) $lot->getKey()] ?? 0;
    }

    /** The same for several lots in one query. @param list<string> $lotIds @return array<string, int> only lots with something held */
    public static function many(array $lotIds): array
    {
        return $lotIds === [] ? [] : DB::table('sack_advance_lots as l')->join('sack_advances as a', 'a.id', '=', 'l.sack_advance_id')->whereIn('l.cold_lot_id', $lotIds)->whereNull('a.undone_at')
            ->groupBy('l.cold_lot_id')->selectRaw('l.cold_lot_id, sum(l.sacks - '.self::FREED.') as n')->pluck('n', 'cold_lot_id')->map(fn ($n) => (int) $n)->filter(fn (int $n) => $n > 0)->all();
    }

    /** SQL: sacks of the row l of sack_advance_lots that were let go. */
    public const FREED = "coalesce((select sum(s.sacks) from sack_advance_steps s where s.sack_advance_id = l.sack_advance_id and s.cold_lot_id = l.cold_lot_id and s.kind = 'freed' and s.undone_at is null), 0)";

    /** In plain words why they are held; null = nothing is held. Names no sum, and the lender only to who may see advances: who carries sacks need not know from whom a farmer borrowed. */
    public static function why(ColdLot $lot): ?string
    {
        $ids = DB::table('sack_advance_lots as l')->join('sack_advances as a', 'a.id', '=', 'l.sack_advance_id')->where('l.cold_lot_id', $lot->getKey())->whereNull('a.undone_at')->whereRaw('l.sacks > '.self::FREED)->distinct()->pluck('a.lender_party_id');

        if ($ids->isEmpty()) {
            return null;
        }
        if (! Access::allows('agri.rice_mill.advance.view')) {
            return (string) __('sack_advances.held_some');
        }

        return (string) __('sack_advances.held_for', ['name' => Party::query()->withoutGlobalScope('business')->whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', '), 'n' => Display::number(self::on($lot))]);
    }

    /** What stands for one advance: rows with sacks, freed and held. @return \Illuminate\Support\Collection<int, \App\Modules\SackAdvances\Models\SackAdvanceLot> */
    public static function of(SackAdvance $a): \Illuminate\Support\Collection
    {
        $a->loadMissing(['lots.lot', 'steps']);

        return $a->lots->each(function ($l) use ($a) {
            $freed = (int) $a->steps->filter(fn ($s) => $s->kind === 'freed' && $s->stands() && $s->cold_lot_id === $l->cold_lot_id)->sum('sacks');
            $l->setAttribute('freed', $freed)->setAttribute('held', $a->stands() ? max(0, $l->sacks - $freed) : 0);
        })->toBase();
    }
}
