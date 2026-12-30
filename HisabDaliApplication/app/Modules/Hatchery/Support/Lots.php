<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Modules\Hatchery\Models\HatchLot;
use App\Modules\Hatchery\Models\HatchMove;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.05 The only writer of hatch_lots and hatch_moves: spawn in whole grams,
 * fry in pieces.
 *
 *  - What is left is always the sum of the moves that stand; it never goes
 *    below zero, looked at while the lot is locked.
 *  - Spawn put into a nursery is a new lot of fry without a number; the
 *    number comes the day they are counted, at once or in several goes.
 *  - Lock order: the business, then the lots by id.
 *
 * Added by hand (batch 47).
 */
final class Lots
{
    /**
     * Spawn (or fry at once) that came out of a round. $data: form_key,
     * stage, qty (grams or pieces, int), day, size, per_kg,
     * livestock_unit_id, place, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws HatchException run_gone, day_ahead, day_before, qty, pond
     */
    public static function make(HatchRun $given, array $data, ?string $userId): HatchLot
    {
        return DB::transaction(function () use ($given, $data, $userId) {
            $run = Rounds::lock($given);
            $again = self::again($run->business_id, $data['form_key']);

            if ($again !== null) {
                return $again;
            }

            $run->state === HatchRun::CANCELLED && throw new HatchException('run_gone');
            $qty = (int) $data['qty'];
            $qty > 0 || throw new HatchException('qty', [], 'qty');
            $lot = self::lot($run, (string) $data['stage'], $data, HatchSettings::day((string) $data['day'], $run->day->toDateString()), $userId);
            self::move($lot, 'made', $qty, (string) $data['day'], ['form_key' => $data['form_key']], $userId);
            Audit::record('agri.fishery.hatchery.lot.made', $lot, summary: self::said('made', $lot, $qty), business: (string) $lot->business_id);

            return $lot;
        });
    }

    /**
     * Spawn into a nursery pond or tank. $data: form_key, qty (grams), day,
     * livestock_unit_id, place, note; and when they were counted already:
     * pieces, counted_on, size, per_kg.
     *
     * @param  array<string, mixed>  $data
     * @return HatchLot the fry
     *
     * @throws HatchException spawn_only, gone, qty, short, day_ahead, day_before, pond
     */
    public static function nurse(HatchLot $given, array $data, ?string $userId): HatchLot
    {
        return DB::transaction(function () use ($given, $data, $userId) {
            $spawn = self::lock($given);
            $again = self::again($spawn->business_id, $data['form_key']);

            if ($again !== null) {
                return $again;
            }

            $spawn->isSpawn() || throw new HatchException('spawn_only');
            $day = HatchSettings::day((string) $data['day'], $spawn->day->toDateString());
            $fry = self::lot($spawn->run, HatchLot::FRY, $data, $day, $userId, $spawn);
            self::out($spawn, 'nursed', (int) $data['qty'], $day, ['to_lot_id' => (string) $fry->getKey(), 'form_key' => $data['form_key']], $userId);
            Audit::record('agri.fishery.hatchery.lot.nursed', $fry, summary: self::said('nursed', $spawn, (int) $data['qty']), business: (string) $fry->business_id);
            (int) ($data['pieces'] ?? 0) > 0 && self::counted($fry, ['form_key' => (string) Str::uuid(), 'day' => ($data['counted_on'] ?? null) ?: $day, 'pieces' => (int) $data['pieces']] + $data, $userId);

            return $fry;
        });
    }

    /**
     * Fry of a nursery were counted: so many more are there. $data: form_key,
     * day, pieces, size, per_kg, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws HatchException fry_only, gone, qty, day_ahead, day_before
     */
    public static function counted(HatchLot $given, array $data, ?string $userId): HatchMove
    {
        return DB::transaction(function () use ($given, $data, $userId) {
            $lot = self::lock($given);

            if (($again = self::moveAgain($lot, $data['form_key'])) !== null) {
                return $again;
            }

            $lot->isSpawn() && throw new HatchException('fry_only');
            $n = (int) $data['pieces'];
            $n > 0 || throw new HatchException('qty', [], 'pieces');
            $day = HatchSettings::day((string) $data['day'], $lot->day->toDateString());
            $lot->forceFill(array_filter(['size' => HatchPlaces::words($data['size'] ?? null, 60), 'per_kg' => ((int) ($data['per_kg'] ?? 0)) ?: null]))->save();
            $move = self::move($lot, 'made', $n, $day, ['form_key' => $data['form_key'], 'note' => $data['note'] ?? null], $userId);
            Audit::record('agri.fishery.hatchery.lot.counted', $lot, summary: self::said('counted', $lot, $n), business: (string) $lot->business_id);
            $given->setRawAttributes($lot->getAttributes(), true);

            return $move;
        });
    }

    /**
     * Died, given away or counted again. $data: form_key, kind (dead, given,
     * count), qty (for a count: how much was found), day, note.
     *
     * @param  array<string, mixed>  $data
     * @return HatchMove|null null when a count finds what the list says
     *
     * @throws HatchException gone, qty, short, day_ahead, day_before
     */
    public static function write(HatchLot $given, array $data, ?string $userId): ?HatchMove
    {
        in_array($data['kind'], HatchMove::BY_HAND, true) || throw new \InvalidArgumentException('No such move: '.$data['kind']);

        return DB::transaction(function () use ($given, $data, $userId) {
            $lot = self::lock($given);

            if (($again = self::moveAgain($lot, $data['form_key'])) !== null) {
                return $again;
            }

            $more = ['form_key' => $data['form_key'], 'note' => $data['note'] ?? null];
            $day = HatchSettings::day((string) $data['day'], $lot->day->toDateString());

            if ($data['kind'] !== 'count') {
                $move = self::out($lot, (string) $data['kind'], (int) $data['qty'], $day, $more, $userId);
            } else {
                $diff = (int) $data['qty'] - self::left($lot);
                (int) $data['qty'] < 0 && throw new HatchException('qty', [], 'qty');

                if ($diff === 0) {
                    return null;
                }

                $move = self::move($lot, 'count', $diff, $day, $more, $userId);
            }

            Audit::record('agri.fishery.hatchery.lot.'.$data['kind'], $lot, summary: self::said((string) $data['kind'], $lot, abs((int) $move->qty)), business: (string) $lot->business_id);

            return $move;
        });
    }

    /**
     * So much leaves a lot that is locked already: for this class, HatchSales
     * and FromHatchery, inside their transaction.
     *
     * @param  array<string, mixed>  $more  form_key, note, to_lot_id, hatch_sale_line_id, livestock_batch_id, worth_paisa
     *
     * @throws HatchException qty, short, day_before
     */
    public static function out(HatchLot $lot, string $kind, int $qty, string $day, array $more, ?string $userId, string $field = 'qty'): HatchMove
    {
        $qty > 0 || throw new HatchException('qty', [], $field);
        HatchSettings::day($day, $lot->day->toDateString());
        $left = self::left($lot);
        $qty > $left && throw new HatchException('short', ['lot' => HatchWords::lot($lot), 'left' => HatchWords::left($lot, $left)], $field);

        return self::move($lot, $kind, -$qty, $day, $more, $userId);
    }

    /**
     * One line was written wrongly. A sale goes back on its own page, fry in a
     * pond with FromHatchery::back(), spawn in a nursery with the fry it became.
     *
     * @throws HatchException undone, on_sale, in_cycle, short_back
     */
    public static function undoMove(HatchMove $given, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            $lot = self::lock($given->lot, false);
            $move = HatchMove::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $move->isUndone() && throw new HatchException('undone', [], 'reason');
            $move->kind === 'sold' && throw new HatchException('on_sale', [], 'reason');
            $move->kind === 'own_pond' && throw new HatchException('in_cycle', [], 'reason');

            if ($move->kind === 'nursed') {
                self::undoLot($move->toLot, $reason, $userId);

                return;
            }
            // The first entry of a lot out of a round is the lot itself; a later count of its fry is only a count.
            if ($move->kind === 'made' && $lot->from_lot_id === null && (string) $move->form_key === (string) $lot->form_key) {
                self::undoLot($lot, $reason, $userId);

                return;
            }

            self::cross($move, $reason, $userId);
            Audit::record('agri.fishery.hatchery.lot.undone', $lot, summary: (string) __('hatchery.audit.move_undone', ['what' => __('hatchery.moves.'.$move->kind, [], 'bn'), 'lot' => HatchWords::lot($lot, 'bn'), 'reason' => $reason], 'bn'), business: (string) $lot->business_id);
        });
    }

    /** The whole lot was written wrongly: only while nothing left it. Fry go back into the spawn they came from. @throws HatchException undone, used */
    public static function undoLot(HatchLot $given, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            $rows = self::lockAll((string) $given->business_id, array_filter([(string) $given->getKey(), (string) $given->from_lot_id]));
            $lot = $rows[(string) $given->getKey()];
            $lot->isUndone() && throw new HatchException('undone', [], 'reason');
            $moves = HatchMove::query()->withoutGlobalScope('business')->standing()->where('hatch_lot_id', $lot->getKey())->get();
            $moves->contains(fn (HatchMove $m) => $m->kind !== 'made') && throw new HatchException('used', ['lot' => HatchWords::lot($lot)], 'reason');
            $moves->each(fn (HatchMove $m) => self::cross($m, $reason, $userId, false));
            HatchMove::query()->withoutGlobalScope('business')->standing()->where('kind', 'nursed')->where('to_lot_id', $lot->getKey())->get()->each(fn (HatchMove $m) => self::cross($m, $reason, $userId, false));
            $lot->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 300)])->save();
            Audit::record('agri.fishery.hatchery.lot.undone', $lot, summary: (string) __('hatchery.audit.lot_undone', ['lot' => HatchWords::lot($lot, 'bn'), 'reason' => $reason], 'bn'), business: (string) $lot->business_id);
            $given->setRawAttributes($lot->getAttributes(), true);
        });
    }

    /** Take one move out of the sum; the lot is locked already. @throws HatchException short_back */
    public static function cross(HatchMove $move, string $reason, ?string $userId, bool $check = true): void
    {
        $move->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 300)])->save();
        $check && $move->qty > 0 && self::left($move->lot) < 0 && throw new HatchException('short_back', ['lot' => HatchWords::lot($move->lot)], 'reason');
    }

    public static function left(HatchLot $lot): int
    {
        return self::leftMany([(string) $lot->getKey()])[(string) $lot->getKey()] ?? 0;
    }

    /** What is left of many lots. @param list<string> $ids @return array<string, int> */
    public static function leftMany(array $ids): array
    {
        return $ids === [] ? [] : DB::table('hatch_moves')->whereIn('hatch_lot_id', $ids)->whereNull('undone_at')->groupBy('hatch_lot_id')->selectRaw('hatch_lot_id, sum(qty)::bigint as n')->pluck('n', 'hatch_lot_id')->map(fn ($n) => (int) $n)->all();
    }

    /** What stands of many lots by kind of move (signed). @param list<string> $ids @return array<string, array<string, int>> */
    public static function sums(array $ids): array
    {
        $out = [];

        foreach ($ids === [] ? [] : DB::table('hatch_moves')->whereIn('hatch_lot_id', $ids)->whereNull('undone_at')->groupBy('hatch_lot_id', 'kind')->selectRaw('hatch_lot_id, kind, sum(qty)::bigint as n')->get() as $r) {
            $out[$r->hatch_lot_id][$r->kind] = (int) $r->n;
        }

        return $out;
    }

    /** Lots with something left, or fry in a nursery that were not counted yet. @return Collection<int, HatchLot> with left (int) and nursing (bool) set */
    public static function here(Business $business, ?string $stage = null): Collection
    {
        $lots = self::query($business)->standing()->when($stage, fn ($q) => $q->where('stage', $stage))->with(['run.operation', 'pond.asset'])
            ->where(fn (Builder $q) => $q->whereRaw('(select coalesce(sum(m.qty), 0) from hatch_moves m where m.hatch_lot_id = hatch_lots.id and m.undone_at is null) > 0')
                ->orWhereRaw("(hatch_lots.stage = 'fry' and not exists (select 1 from hatch_moves m where m.hatch_lot_id = hatch_lots.id and m.kind = 'made' and m.undone_at is null))"))
            ->orderBy('stage', 'desc')->orderByDesc('day')->orderByDesc('created_at')->limit((int) HatchSettings::get('list_max'))->get();
        $left = self::leftMany($lots->modelKeys());

        return $lots->each(function (HatchLot $l) use ($left) {
            $l->setAttribute('left', $left[(string) $l->getKey()] ?? 0)->setAttribute('nursing', ! isset($left[(string) $l->getKey()]))->syncOriginal();
        });
    }

    /** @return Builder<HatchLot> */
    public static function query(Business $business): Builder
    {
        return HatchLot::query()->withoutGlobalScope('business')->where('hatch_lots.business_id', $business->getKey());
    }

    /** One of this farm, or 404. */
    public static function find(Business $business, mixed $id): HatchLot
    {
        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return self::query($business)->with(['run.operation', 'pond.asset', 'fromLot.run.operation'])->findOrFail($id);
    }

    /**
     * "৩.৫ হাজার" in pieces, "১.২ কেজি" in grams: always whole.
     *
     * @throws HatchException whole
     */
    public static function base(string $said, int $size, string $field = 'qty'): int
    {
        $milli = Num::parse($said, Num::QTY) * $size;
        $milli % 1000 !== 0 && throw new HatchException('whole', [], $field);

        return intdiv($milli, 1000);
    }

    /** The lot, held; the business before it. @throws HatchException gone */
    public static function lock(HatchLot $lot, bool $standing = true): HatchLot
    {
        $row = self::lockAll((string) $lot->business_id, [(string) $lot->getKey()])[(string) $lot->getKey()];
        $standing && $row->isUndone() && throw new HatchException('gone');

        return $row;
    }

    /** @param list<string> $ids @return array<string, HatchLot> by id */
    public static function lockAll(string $businessId, array $ids): array
    {
        Business::query()->whereKey($businessId)->lockForUpdate()->first();
        $rows = HatchLot::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy(fn (HatchLot $l) => (string) $l->getKey())->all();
        count($rows) === count(array_unique($ids)) || throw new HatchException('lot', [], 'lines');

        return $rows;
    }

    /** The owner deletes the account: words of the closed farms go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        $mine = fn () => DB::table('businesses')->where('owner_id', $userId)->select('id');

        foreach (['hatch_broods' => ['note', 'origin_note', 'place'], 'hatch_brood_moves' => ['note', 'undo_reason'], 'hatch_runs' => ['note', 'injection', 'by_whom', 'place', 'finish_note'], 'hatch_costs' => ['note', 'from_whom', 'undo_reason'], 'hatch_lots' => ['note', 'place', 'undo_reason'],
            'hatch_moves' => ['note', 'undo_reason'], 'hatch_sales' => ['note', 'undo_reason']] as $table => $columns) {
            DB::table($table)->whereIn('business_id', $mine())->update(array_fill_keys($columns, null) + ['updated_at' => now()]);
        }
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data */
    private static function lot(HatchRun $run, string $stage, array $data, string $day, ?string $userId, ?HatchLot $from = null): HatchLot
    {
        $lot = new HatchLot;
        $lot->forceFill([
            'business_id' => $run->business_id, 'hatch_run_id' => $run->getKey(), 'from_lot_id' => $from?->getKey(), 'stage' => $stage, 'unit' => HatchLot::UNITS[$stage], 'species' => $run->species, 'day' => $day,
            'size' => $stage === HatchLot::FRY ? HatchPlaces::words($data['size'] ?? null, 60) : null, 'per_kg' => $stage === HatchLot::FRY ? (((int) ($data['per_kg'] ?? 0)) ?: null) : null,
            'note' => HatchPlaces::words($data['note'] ?? null, 200), 'form_key' => $data['form_key'], 'created_by' => $userId,
        ] + HatchPlaces::of(Business::query()->findOrFail($run->business_id), $data))->save();

        return $lot->setRelation('run', $run);
    }

    /** @param array<string, mixed> $more */
    private static function move(HatchLot $lot, string $kind, int $qty, string $day, array $more, ?string $userId): HatchMove
    {
        $more['note'] = HatchPlaces::words($more['note'] ?? null, 200);
        $move = new HatchMove;
        $move->forceFill(['business_id' => $lot->business_id, 'hatch_lot_id' => $lot->getKey(), 'kind' => $kind, 'qty' => $qty, 'day' => $day, 'created_by' => $userId] + $more)->save();

        return $move->setRelation('lot', $lot);
    }

    private static function again(string $businessId, mixed $formKey): ?HatchLot
    {
        return HatchLot::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('form_key', $formKey)->first();
    }

    private static function moveAgain(HatchLot $lot, mixed $formKey): ?HatchMove
    {
        return HatchMove::query()->withoutGlobalScope('business')->where('business_id', $lot->business_id)->where('form_key', $formKey)->first();
    }

    private static function said(string $what, HatchLot $lot, int $qty): string
    {
        return (string) __('hatchery.audit.'.$what, ['lot' => HatchWords::lot($lot, 'bn'), 'qty' => HatchWords::qty($qty, $lot->unit, 'bn'), 'round' => (string) $lot->run?->operation?->code], 'bn');
    }
}
