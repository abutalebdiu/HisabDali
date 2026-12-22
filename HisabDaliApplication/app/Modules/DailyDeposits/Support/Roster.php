<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Vehicles\Support\Vehicles;
use Illuminate\Support\Collection;

/**
 * M38 What the daily deposit asks the vehicles and drivers of M37: who
 * drives which vehicle in which shift. The one place that knows their
 * classes. Added by hand (batch 21).
 */
final class Roster
{
    /** Duties that count on this day, substitutes in place of the regular driver. @return Collection<int, VehicleDuty> */
    public static function on(string $businessId, string $day): Collection
    {
        return self::whole(Duties::on($businessId, $day))
            // A vehicle sold or put away brings nothing after that day.
            ->filter(fn (VehicleDuty $d) => $d->vehicle->isActive() || ($d->vehicle->status_on !== null && $day <= $d->vehicle->status_on->toDateString()))
            ->values();
    }

    /** Regular duties that go on today or later, for whom a target can be written. @return Collection<int, VehicleDuty> */
    public static function current(string $businessId, string $from): Collection
    {
        return self::whole(VehicleDuty::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('is_substitute', false)
            ->where(fn ($q) => $q->whereNull('to_on')->orWhere('to_on', '>=', $from))->orderBy('from_on')->get())
            ->filter(fn (VehicleDuty $d) => $d->vehicle->isActive() && ! $d->driver->isLeft())->values();
    }

    /** @param Collection<int, VehicleDuty> $duties @return Collection<int, VehicleDuty> */
    private static function whole(Collection $duties): Collection
    {
        $duties = \Illuminate\Database\Eloquent\Collection::make($duties->all());
        $duties->loadMissing(['vehicle', 'driver.party', 'replaces.driver']);

        return $duties->filter(fn (VehicleDuty $d) => $d->vehicle !== null && $d->driver?->party !== null)->values();
    }

    public static function label(?Asset $asset): string
    {
        return $asset === null ? '' : Vehicles::label($asset);
    }

    public static function kind(Asset $asset): string
    {
        return Vehicles::kindOf($asset);
    }

    /** Papers that are over, for a whole list at once: shown, never a reason to refuse money. @return array<string, list<string>> id of the duty => words */
    public static function warnings(Business $business, string $day): array
    {
        return Duties::warningsOf($business, self::on((string) $business->getKey(), $day), $day);
    }
}
