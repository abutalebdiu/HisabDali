<?php

namespace App\Modules\Rentals\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Vehicles\Support\Vehicles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M39.01 When a vehicle is taken by a rental and when it is free. Whoever
 * writes a time locks the row of the vehicle first (lock), so of two people
 * who press at once the second one sees what the first one wrote. A vehicle
 * that is out over its time is taken until it is back. Reads only. Added by
 * hand (batch 24).
 */
final class VehicleDays
{
    /** The vehicle's row, locked; inside a transaction, after the rental's own rows. */
    public static function lock(string $assetId): Asset
    {
        return Asset::query()->withoutGlobalScope('business')->whereKey($assetId)->lockForUpdate()->firstOrFail();
    }

    /** The first rental in the way of this time, with the minutes between two rentals, or null. */
    public static function clash(string $assetId, CarbonImmutable $from, CarbonImmutable $to, int $gap, ?string $exceptId = null): ?Rental
    {
        [$from, $to] = [$from->utc(), $to->utc()];

        return Rental::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->whereIn('state', Rental::HOLDS)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where('from_at', '<', $to->addMinutes($gap))
            ->where(fn ($q) => $q->where('to_at', '>', $from->subMinutes($gap))
                // Out and late: nobody knows when it comes, so it is taken now.
                ->when($from->subMinutes($gap)->lessThan(CarbonImmutable::now()), fn ($late) => $late->orWhere('state', Rental::ACTIVE)))
            ->orderBy('from_at')->with(['operation', 'party'])->first();
    }

    /**
     * Active vehicles that are free for a whole time.
     *
     * @return Collection<int, Asset>
     */
    public static function free(Business $business, CarbonImmutable $from, CarbonImmutable $to, ?string $exceptId = null): Collection
    {
        [$from, $to] = [$from->utc(), $to->utc()];
        $gap = (int) RentalSettings::of($business)['gap_minutes'];
        $taken = Rental::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('state', Rental::HOLDS)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->where('from_at', '<', $to->addMinutes($gap))
            ->where(fn ($q) => $q->where('to_at', '>', $from->subMinutes($gap))
                ->when($from->subMinutes($gap)->lessThan(CarbonImmutable::now()), fn ($late) => $late->orWhere('state', Rental::ACTIVE)))
            ->pluck('asset_id')->map(fn ($id) => (string) $id)->all();

        return Vehicles::query($business)->whereNotIn('assets.id', $taken)->orderBy('assets.code')->get();
    }

    /**
     * Rentals of some days per vehicle, for the calendar: what holds the
     * vehicle, and what was there and is back.
     *
     * @return array<string, Collection<int, Rental>> vehicle id => rentals by their beginning
     */
    public static function between(string $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$from, $to] = [$from->utc(), $to->utc()];

        return Rental::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('state', '!=', Rental::CANCELLED)->where('from_at', '<', $to)
            ->where(fn ($q) => $q->whereRaw('coalesce(back_at, to_at) > ?', [$from])->orWhere('state', Rental::ACTIVE))
            ->with(['operation', 'party'])->orderBy('from_at')->get()->groupBy(fn (Rental $r) => (string) $r->asset_id)->all();
    }

    /** Until when a rental takes the vehicle, as far as anybody knows now. */
    public static function until(Rental $rental): CarbonImmutable
    {
        return match (true) {
            $rental->back_at !== null => $rental->back_at,
            $rental->state === Rental::ACTIVE && $rental->to_at->isPast() => CarbonImmutable::now(),
            default => $rental->to_at,
        };
    }
}
