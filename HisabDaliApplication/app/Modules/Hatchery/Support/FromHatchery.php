<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Modules\Hatchery\Models\HatchLot;
use App\Modules\Hatchery\Models\HatchMove;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.05 The door for the culture cycles (FishCycles): fry of the own hatchery
 * or nursery into an own pond. No money moves; the round and the cycle know
 * of each other through hatch_moves.livestock_batch_id, and what he says they
 * are worth is only kept (worth_paisa, in no book), for M85.06.
 *
 *     $options = FromHatchery::options($business);                                     // for the form
 *     $move = FromHatchery::take($business, $lotId, 5000, $batch, $day, $userId);      // in your transaction, with the cycle
 *     FromHatchery::back($business, (string) $move->id, $reason, $userId);             // the same, undone with the cycle's own row
 *
 * Lock order: the business, then the lot. Added by hand (batch 47).
 */
final class FromHatchery
{
    /**
     * Fry that can be put into a pond.
     *
     * @return array<string, array{label: string, species: string, size: ?string, left: int, per_kg: ?int, day: string, round: string}> by lot id
     */
    public static function options(Business $business): array
    {
        return Lots::here($business, HatchLot::FRY)->filter(fn (HatchLot $l) => $l->getAttribute('left') > 0)->mapWithKeys(fn (HatchLot $l) => [(string) $l->getKey() => [
            'label' => HatchWords::option($l, (int) $l->getAttribute('left')), 'species' => $l->species, 'size' => $l->size, 'left' => (int) $l->getAttribute('left'), 'per_kg' => $l->per_kg, 'day' => $l->day->toDateString(), 'round' => (string) $l->run?->operation?->code,
        ]])->all();
    }

    /**
     * So many fry leave the lot for this cycle.
     *
     * @throws HatchException lot, gone, fry_only, qty, short, day_ahead, day_before; the words are userMessage()
     */
    public static function take(Business $business, HatchLot|string $lot, int $pieces, LivestockBatch $batch, string $day, ?string $userId, ?int $worthPaisa = null): HatchMove
    {
        return DB::transaction(function () use ($business, $lot, $pieces, $batch, $day, $userId, $worthPaisa) {
            $id = $lot instanceof HatchLot ? (string) $lot->getKey() : $lot;
            Str::isUuid($id) && (string) $batch->business_id === (string) $business->getKey() || throw new HatchException('lot', [], 'lines');
            $row = Lots::lockAll((string) $business->getKey(), [$id])[$id];
            $row->isUndone() && throw new HatchException('gone');
            $row->isSpawn() && throw new HatchException('fry_only');
            $move = Lots::out($row, 'own_pond', $pieces, $day, ['livestock_batch_id' => (string) $batch->getKey(), 'worth_paisa' => $worthPaisa], $userId);
            Audit::record('agri.fishery.hatchery.lot.own_pond', $row, summary: (string) __('hatchery.audit.own_pond', ['lot' => HatchWords::lot($row, 'bn'), 'qty' => HatchWords::qty($pieces, 'piece', 'bn'), 'cycle' => $batch->label()], 'bn'), business: $business);

            return $move;
        });
    }

    /** They are in the lot again. Nothing happens when it was given back already. @throws HatchException lot */
    public static function back(Business $business, HatchMove|string $move, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($business, $move, $reason, $userId) {
            $id = $move instanceof HatchMove ? (string) $move->getKey() : $move;
            $row = HatchMove::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', 'own_pond')->find($id) ?? throw new HatchException('lot', [], 'reason');
            $lot = Lots::lockAll((string) $business->getKey(), [(string) $row->hatch_lot_id])[(string) $row->hatch_lot_id];
            $row = HatchMove::query()->withoutGlobalScope('business')->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($row->isUndone()) {
                return;
            }

            Lots::cross($row, $reason, $userId);
            Audit::record('agri.fishery.hatchery.lot.undone', $lot, summary: (string) __('hatchery.audit.move_undone', ['what' => __('hatchery.moves.own_pond', [], 'bn'), 'lot' => HatchWords::lot($lot, 'bn'), 'reason' => $reason], 'bn'), business: $business);
        });
    }

    /**
     * What a cycle got out of the own hatchery, for its page.
     *
     * @return list<array{move_id: string, lot_id: string, label: string, pieces: int, day: string, worth_paisa: ?int, round_id: string}>
     */
    public static function of(LivestockBatch $batch): array
    {
        return HatchMove::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $batch->getKey())->with('lot.run.operation')->orderBy('day')->orderBy('created_at')->get()
            ->map(fn (HatchMove $m) => ['move_id' => (string) $m->getKey(), 'lot_id' => (string) $m->hatch_lot_id, 'label' => HatchWords::lot($m->lot).' · '.Display::digits((string) $m->lot->run?->operation?->code), 'pieces' => -$m->qty, 'day' => $m->day->toDateString(), 'worth_paisa' => $m->worth_paisa, 'round_id' => (string) $m->lot->hatch_run_id])->all();
    }
}
