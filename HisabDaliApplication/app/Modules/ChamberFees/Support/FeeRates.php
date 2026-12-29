<?php

namespace App\Modules\ChamberFees\Support;

use App\Models\Business;
use App\Modules\ChamberFees\Models\ChamberFeeRate;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M76.02 What a visit costs from which day. The only writer of
 * chamber_fee_rates. Of a kind the newest that has begun counts; a fee that
 * was taken keeps its own sum, so a rate can always be put right. No fee is
 * proposed by the software. Added by hand (batch 44).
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

    /** What counts on a day. @return array<string, ?ChamberFeeRate> by kind; null = not set */
    public static function on(Business $business, string $day): array
    {
        $found = self::query($business)->where('starts_on', '<=', $day)->orderBy('starts_on')->get()->keyBy('kind');

        return array_combine(ChamberFeeRate::KINDS, array_map(fn (string $k) => $found[$k] ?? null, ChamberFeeRate::KINDS));
    }

    /** @param array{kind: string, amount_paisa: int, starts_on: string, within_days?: ?int} $data @throws ChamberException rate_twice */
    public static function save(Business $business, ?ChamberFeeRate $rate, array $data, string $userId): ChamberFeeRate
    {
        return DB::transaction(function () use ($business, $rate, $data, $userId) {
            ChamberSettings::lock($business);
            $new = $rate === null;
            $rate ??= (new ChamberFeeRate)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
            self::query($business)->where('kind', $data['kind'])->where('starts_on', $data['starts_on'])->when(! $new, fn ($q) => $q->whereKeyNot($rate->getKey()))->exists() && throw new ChamberException('rate_twice', [], 'starts_on', 'chamber_fees');
            // Whoever comes for the first time has no last visit to count from.
            $rate->forceFill(['kind' => $data['kind'], 'amount_paisa' => $data['amount_paisa'], 'starts_on' => $data['starts_on'], 'within_days' => $data['kind'] === 'new' ? null : ($data['within_days'] ?? null)])->save();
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
