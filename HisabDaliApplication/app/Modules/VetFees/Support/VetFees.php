<?php

namespace App\Modules\VetFees\Support;

use App\Models\Business;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetFees\Models\VetFee;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M78.02, M78.04 The fees of a vet clinic, and the only writer of vet_fees.
 * Of a kind, an animal and a name the newest that has begun counts; a fee
 * for this animal goes before one for all. A bill keeps its own sums, so a
 * fee can always be put right. No fee is proposed by the software.
 * Added by hand (batch 45).
 */
final class VetFees
{
    public const MAX = 300;

    /** @return Builder<VetFee> */
    public static function query(Business $business): Builder
    {
        return VetFee::query()->withoutGlobalScope('business')->where('vet_fees.business_id', $business->getKey());
    }

    /** All, by kind, the newest first. @return Collection<int, VetFee> */
    public static function of(Business $business): Collection
    {
        return self::query($business)->orderByRaw("array_position(array['clinic','again','farm','further','way','work']::varchar[], kind)")->orderBy('name')->orderByRaw('species nulls first')->orderByDesc('starts_on')->get()->toBase();
    }

    /** What counts on a day: one row for a kind, an animal and a name. @return Collection<int, VetFee> */
    public static function on(Business $business, string $day): Collection
    {
        return self::of($business)->filter(fn (VetFee $f) => $f->starts_on->toDateString() <= $day)->unique(self::key(...))->filter(fn (VetFee $f) => $f->active)->values();
    }

    /** The fee of a kind for an animal among those of a day (on()): its own, or the one for all; null = not set. @param Collection<int, VetFee> $day */
    public static function pick(Collection $day, string $kind, ?string $species): ?VetFee
    {
        $of = $day->where('kind', $kind);

        return $of->first(fn (VetFee $f) => $f->species !== null && $f->species === $species) ?? $of->first(fn (VetFee $f) => $f->species === null);
    }

    /** Other work that is offered on a day for these animals, its own price before the one for all. @param Collection<int, VetFee> $day @param list<string> $species @return Collection<int, VetFee> */
    public static function work(Collection $day, array $species): Collection
    {
        return $day->where('kind', 'work')->filter(fn (VetFee $f) => $f->species === null || in_array($f->species, $species, true))
            ->sortBy(fn (VetFee $f) => $f->species === null ? 1 : 0)->unique(fn (VetFee $f) => mb_strtolower((string) $f->name))->sortBy('name')->values();
    }

    /** @param array{kind: string, name?: ?string, species?: ?string, amount_paisa: int, starts_on: string, within_days?: ?int} $data @throws VetException name, days, twice, too_many */
    public static function save(Business $business, ?VetFee $fee, array $data, string $userId): VetFee
    {
        return DB::transaction(function () use ($business, $fee, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['vet.fee:'.$business->getKey()]);
            $new = $fee === null;
            $fee ??= (new VetFee)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
            $name = $data['kind'] === 'work' ? trim((string) ($data['name'] ?? '')) : null;
            $days = $data['kind'] === 'again' ? (int) ($data['within_days'] ?? 0) : null;
            // The way is the same for every animal.
            $species = $data['kind'] === 'way' ? null : (($data['species'] ?? null) ?: null);
            $name === '' && throw new VetException('name', [], 'name', 'vet_fees');
            $days === 0 && throw new VetException('days', [], 'within_days', 'vet_fees');
            $new && self::query($business)->count() >= self::MAX && throw new VetException('too_many', ['max' => self::MAX], 'kind', 'vet_fees');
            self::query($business)->where('kind', $data['kind'])->where('starts_on', $data['starts_on'])->whereRaw("coalesce(species, '') = ?", [(string) $species])->whereRaw("lower(coalesce(name, '')) = ?", [mb_strtolower((string) $name)])->when(! $new, fn ($q) => $q->whereKeyNot($fee->getKey()))->exists()
                && throw new VetException('twice', [], 'starts_on', 'vet_fees');
            $fee->forceFill(['kind' => $data['kind'], 'name' => $name, 'species' => $species, 'amount_paisa' => max(0, (int) $data['amount_paisa']), 'starts_on' => $data['starts_on'], 'within_days' => $days, 'active' => true]);
            $fee->save();
            $changes = $new ? [] : Audit::diff($fee, ['created_by', 'business_id']);
            // The list hangs in the clinic for everybody to read: its sums are no secret.
            Audit::record('health.vet.fee.'.($new ? 'created' : 'updated'), $fee, summary: __('vet_fees.audit.'.($new ? 'created' : 'updated'), ['fee' => $fee->label('bn')], 'bn'), changes: $changes, business: $business);

            return $fee;
        });
    }

    /** Written by mistake. Bills keep their own sums. */
    public static function delete(VetFee $fee): void
    {
        DB::transaction(function () use ($fee) {
            $fee->delete();
            Audit::record('health.vet.fee.deleted', $fee, summary: __('vet_fees.audit.deleted', ['fee' => $fee->label('bn')], 'bn'), business: (string) $fee->business_id);
        });
    }

    /** One line of the list: kind, animal and name. */
    public static function key(VetFee $fee): string
    {
        return $fee->kind.'|'.$fee->species.'|'.mb_strtolower((string) $fee->name);
    }
}
