<?php

namespace App\Modules\Trips\Support;

use App\Modules\Drivers\Support\Duties;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Support\RentalWords;
use App\Modules\Trips\Models\Trip;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M39.04 What is said about a trip that is not over, never refused: the
 * vehicle or the driver is on another trip on one of these days, the vehicle
 * is rented out then, or a paper is over. Reads only. Added by hand (batch 24).
 */
final class TripWatch
{
    /** @return list<string> words for people */
    public static function of(Trip $trip): array
    {
        if (! $trip->isOpen()) {
            return [];
        }

        $today = TripSettings::today();
        $from = $trip->from_on->toDateString();
        // Nobody knows when one on the road comes back: at least it is out today.
        $to = max($trip->to_on?->toDateString() ?? $from, $trip->state === Trip::ACTIVE ? $today : $from);
        $words = [];

        $others = Trip::query()->withoutGlobalScope('business')->where('business_id', $trip->business_id)->whereKeyNot($trip->getKey())->whereIn('state', [Trip::PLANNED, Trip::ACTIVE])
            ->where(fn ($q) => $q->where('asset_id', $trip->asset_id)->when($trip->driver_id, fn ($d) => $d->orWhere('driver_id', $trip->driver_id)))
            ->where('from_on', '<=', $to)
            ->where(fn ($q) => $q->whereRaw('coalesce(to_on, from_on) >= ?', [$from])->when($from <= $today, fn ($late) => $late->orWhere('state', Trip::ACTIVE)))
            ->with(['operation', 'driver.party'])->orderBy('from_on')->get();

        foreach ($others as $other) {
            $at = ['trip' => Display::digits($other->code()), 'route' => $other->route_from.' → '.$other->route_to, 'day' => Display::date($other->from_on)];
            $words[] = (string) $other->asset_id === (string) $trip->asset_id
                ? (string) __('trips.watch.vehicle', $at + ['vehicle' => Vehicles::label($trip->asset)])
                : (string) __('trips.watch.driver', $at + ['name' => (string) $other->driver?->displayName()]);
        }

        $start = CarbonImmutable::parse($from, 'Asia/Dhaka')->utc();
        $end = CarbonImmutable::parse($to, 'Asia/Dhaka')->addDay()->utc();
        $rentals = Rental::query()->withoutGlobalScope('business')->where('asset_id', $trip->asset_id)->whereIn('state', Rental::HOLDS)->where('from_at', '<', $end)
            ->where(fn ($q) => $q->where('to_at', '>', $start)->when($start->isPast(), fn ($late) => $late->orWhere('state', Rental::ACTIVE)))->with('operation')->orderBy('from_at')->limit(3)->get();

        foreach ($rentals as $rental) {
            $words[] = (string) __('trips.watch.rental', ['code' => Display::digits((string) $rental->operation?->code), 'from' => RentalWords::time($rental->from_at), 'to' => RentalWords::time($rental->to_at)]);
        }

        return [...$words, ...Duties::warnings($trip->asset, $trip->driver, $from)];
    }
}
