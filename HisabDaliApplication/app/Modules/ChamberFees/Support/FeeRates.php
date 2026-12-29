<?php

namespace App\Modules\ChamberFees\Support;

use App\Models\Business;
use App\Modules\ChamberFees\Models\ChamberFeeRate;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPlaces\Support\Places;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M76.02 What a visit costs from which day. The only writer of
 * chamber_fee_rates. Of a kind the newest that has begun counts; a fee that
 * was taken keeps its own sum, so a rate can always be put right. With several
 * chambers (M76.04) a fee holds for one of them or, without a chamber, for
 * all; that of the chamber counts before the common one. No fee is proposed by
 * the software. Added by hand (batch 44).
 */
final class FeeRates
{
    /** @return Builder<ChamberFeeRate> */
    public static function query(Business $business): Builder
    {
        return ChamberFeeRate::query()->withoutGlobalScope('business')->where('chamber_fee_rates.business_id', $business->getKey());
    }

    /** All, by kind, the newest first. @return Collection<int, ChamberFeeRate> */
    public static function of(Business $business): Collection
    {
        return self::query($business)->orderByRaw("array_position(array['new','old','report']::varchar[], kind)")->orderByDesc('starts_on')->get()->toBase();
    }

    /** What counts on a day, at one chamber or without one. @return array<string, ?ChamberFeeRate> by kind; null = not set */
    public static function on(Business $business, string $day, ?string $place = null): array
    {
        // The last one of a kind stays: common before those of the chamber, older before newer.
        $found = self::query($business)->where('starts_on', '<=', $day)->where(fn (Builder $q) => $q->whereNull('place_id')->when($place, fn (Builder $w) => $w->orWhere('place_id', $place)))->orderByRaw('place_id is not null')->orderBy('starts_on')->get()->keyBy('kind');

        return array_combine(ChamberFeeRate::KINDS, array_map(fn (string $k) => $found[$k] ?? null, ChamberFeeRate::KINDS));
    }

    /** @param array{kind: string, amount_paisa: int, starts_on: string, within_days?: ?int, place?: ?string} $data place: the chamber, empty = all @throws ChamberException rate_twice, which, shut */
    public static function save(Business $business, ?ChamberFeeRate $rate, array $data, string $userId): ChamberFeeRate
    {
        return DB::transaction(function () use ($business, $rate, $data, $userId) {
            ChamberSettings::lock($business);
            $new = $rate === null;
            $rate ??= (new ChamberFeeRate)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
            $place = Places::on($business) && filled($data['place'] ?? null) ? ((string) $rate->place_id === (string) $data['place'] ? (string) $rate->place_id : Places::open($business, (string) $data['place'])) : null;
            self::query($business)->where('kind', $data['kind'])->where('starts_on', $data['starts_on'])->whereRaw('place_id is not distinct from ?::uuid', [$place])->when(! $new, fn ($q) => $q->whereKeyNot($rate->getKey()))->exists() && throw new ChamberException('rate_twice', [], 'starts_on', 'chamber_fees');
            // Whoever comes for the first time has no last visit to count from.
            $rate->forceFill(['place_id' => $place, 'kind' => $data['kind'], 'amount_paisa' => $data['amount_paisa'], 'starts_on' => $data['starts_on'], 'within_days' => $data['kind'] === 'new' ? null : ($data['within_days'] ?? null)])->save();
            // The list hangs in the chamber for everybody to read: its sums are no secret.
            Audit::record('health.chamber.fee.rate', $rate, summary: __('chamber_fees.audit.'.($new ? 'rate_added' : 'rate_changed'), ['kind' => $rate->label('bn')], 'bn'), changes: Audit::diff($rate, ['created_by']), business: $business);

            return $rate;
        });
    }

    public static function delete(ChamberFeeRate $rate): void
    {
        DB::transaction(function () use ($rate) {
            ChamberSettings::lock((string) $rate->business_id);
            $rate->delete();
            Audit::record('health.chamber.fee.rate', $rate, summary: __('chamber_fees.audit.rate_deleted', ['kind' => $rate->label('bn')], 'bn'), business: (string) $rate->business_id);
        });
    }
}
