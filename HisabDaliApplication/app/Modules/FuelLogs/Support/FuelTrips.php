<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Asset;
use App\Models\Voucher;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Support\TripCosts;
use App\Modules\Trips\Support\TripSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M40.02 Which trip (M39.04) or rental (M39.01) a fill was for, who drove
 * the vehicle then, and what the fuel book knows of a trip. The cost of a
 * fill made here carries the operation of the trip, so the trip counts it by
 * itself; road money is a cost of the trip only when it is settled there.
 * Reads only. Added by hand (batch 25).
 */
final class FuelTrips
{
    /** Trips and rentals of the last weeks to choose from, the newest first. @return array<string, string> */
    public static function options(Asset $vehicle): array
    {
        $since = CarbonImmutable::parse(FuelSettings::today())->subDays((int) FuelSettings::get('trip_days'));
        $most = (int) FuelSettings::get('trips_shown');
        $trips = self::trips($vehicle)->whereIn('state', [Trip::PLANNED, Trip::ACTIVE, Trip::COMPLETED])->where(fn ($q) => $q->where('state', '!=', Trip::COMPLETED)->orWhere('to_on', '>=', $since->toDateString()))
            ->with('operation')->orderByDesc('from_on')->limit($most)->get()->mapWithKeys(fn (Trip $t) => [(string) $t->getKey() => $t->route_from.' → '.$t->route_to.' · '.Display::date($t->from_on).' · '.Display::digits($t->code())]);
        $rentals = self::rentals($vehicle)->whereIn('state', [Rental::ACTIVE, Rental::RETURNED, Rental::COMPLETED])->where('to_at', '>=', $since)
            ->with('operation')->orderByDesc('from_at')->limit($most)->get()->mapWithKeys(fn (Rental $r) => [(string) $r->getKey() => __('fuel_logs.rental').' · '.Display::date($r->from_at->setTimezone('Asia/Dhaka')).' · '.Display::digits($r->code())]);

        return $trips->all() + $rentals->all();
    }

    /**
     * The trip or rental a fill goes to. "auto" is the one trip that was on
     * the road that day; with none or several it is nothing. $costs: a cost
     * is written with it, so the trip must still take one.
     *
     * @throws FuelException operation, trip_closed
     */
    public static function find(Asset $vehicle, string $choice, string $day, bool $costs): Trip|Rental|null
    {
        if ($choice === 'none') {
            return null;
        }

        if ($choice === 'auto') {
            $on = self::trips($vehicle)->where('from_on', '<=', $day)->where(fn ($q) => $q->where('state', Trip::ACTIVE)->orWhere(fn ($c) => $c->where('state', Trip::COMPLETED)->where('to_on', '>=', $day)))->limit(2)->get();

            return $on->count() !== 1 || ($costs && self::over($on->first())) ? null : $on->first();
        }

        $trip = self::trips($vehicle)->whereKey($choice)->where('state', '!=', Trip::CANCELLED)->first();

        if ($trip !== null) {
            return $costs && self::over($trip) ? throw new FuelException('trip_closed', ['days' => Display::number((int) TripSettings::get('cost_days'))], 'operation_id') : $trip;
        }

        return self::rentals($vehicle)->whereKey($choice)->whereNotIn('state', [Rental::PLANNED, Rental::CANCELLED])->first() ?? throw new FuelException('operation', [], 'operation_id');
    }

    /** Who drove at that moment: the driver of the trip, else the one on duty. */
    public static function driverAt(Asset $vehicle, CarbonImmutable $at, Trip|Rental|null $for): ?string
    {
        if ($for?->driver_id !== null) {
            return (string) $for->driver_id;
        }

        $on = fn (string $day) => Duties::on((string) $vehicle->business_id, $day)->filter(fn (VehicleDuty $d) => (string) $d->asset_id === (string) $vehicle->getKey())->values();
        $time = $at->format('H:i');
        // A night belongs to the day it began on.
        $night = $on($at->subDay()->toDateString())->first(fn (VehicleDuty $d) => $d->clock('starts_at') !== null && $d->clock('ends_at') <= $d->clock('starts_at') && $time < $d->clock('ends_at'));
        $today = $on($at->toDateString());
        $now = $today->first(function (VehicleDuty $d) use ($time) {
            [$from, $to] = [$d->clock('starts_at'), $d->clock('ends_at')];

            return $from === null || $to === null || ($to > $from ? $time >= $from && $time < $to : $time >= $from);
        });
        $duty = $night ?? $now ?? ($today->count() === 1 ? $today->first() : null);

        return $duty === null ? null : (string) $duty->driver_id;
    }

    /**
     * What the fuel book has of a trip, for its page: by unit how much, the
     * costs counted already, and road money still to be settled there.
     *
     * @return array{count: int, litres: float, booked: int, stock: int, road: int, driver: int}
     */
    public static function sums(string $operationId): array
    {
        $r = FuelFill::query()->standing()->where('fuel_fills.operation_id', $operationId)->leftJoin('vouchers as v', 'v.id', '=', 'fuel_fills.voucher_id')->toBase()
            ->selectRaw("count(*) as n, coalesce(sum(qty) filter (where tank in ('diesel', 'petrol', 'lpg')), 0) as litres,
                coalesce(sum(amount_paisa) filter (where voucher_own and v.status = ?), 0) as booked, coalesce(sum(amount_paisa) filter (where paid_by = 'stock' and v.status = ?), 0) as stock,
                coalesce(sum(amount_paisa) filter (where paid_by = 'road' and coalesce(v.status, '') <> ?), 0) as road, coalesce(sum(amount_paisa) filter (where paid_by = 'driver' and coalesce(v.status, '') <> ?), 0) as driver", array_fill(0, 4, Voucher::POSTED))->first();

        return ['count' => (int) $r->n, 'litres' => round((float) $r->litres, 2), 'booked' => (int) $r->booked, 'stock' => (int) $r->stock, 'road' => (int) $r->road, 'driver' => (int) $r->driver];
    }

    /** Litres to propose when a trip ends, or null. */
    public static function litres(Trip $trip): ?float
    {
        $litres = self::sums((string) $trip->getKey())['litres'];

        return $litres > 0 ? $litres : null;
    }

    private static function over(Trip $trip): bool
    {
        $until = TripCosts::until($trip);

        return $until !== null && FuelSettings::today() > $until;
    }

    private static function trips(Asset $vehicle)
    {
        return Trip::query()->withoutGlobalScope('business')->where('business_id', $vehicle->business_id)->where('asset_id', $vehicle->getKey());
    }

    private static function rentals(Asset $vehicle)
    {
        return Rental::query()->withoutGlobalScope('business')->where('business_id', $vehicle->business_id)->where('asset_id', $vehicle->getKey());
    }

    /** "ঢাকা → চট্টগ্রাম" or the code of a rental, of many operations at once. @param list<string> $ids @return array<string, string> */
    public static function names(array $ids): array
    {
        return $ids === [] ? [] : DB::table('operations as o')->leftJoin('trips as t', 't.operation_id', '=', 'o.id')->whereIn('o.id', $ids)->get(['o.id', 'o.code', 't.route_from', 't.route_to'])
            ->mapWithKeys(fn (object $o) => [(string) $o->id => ($o->route_from !== null ? $o->route_from.' → '.$o->route_to : __('fuel_logs.rental')).' · '.Display::digits((string) $o->code)])->all();
    }
}
