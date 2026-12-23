<?php

namespace App\Modules\Trips\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Operations\Support\Operations;
use App\Modules\Trips\Models\Trip;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M39.04 The way of a trip: planned, on the road (active), finished
 * (completed), or cancelled. The state stands on the operation and on the
 * trip; both are changed here only, under one lock: the operation's row,
 * then the trip's.
 *
 *     Trips::create($business, $data, $userId)   // with its first load, road money, and "it went"
 *     Trips::start($trip, $day, $odometer, …)
 *     Trips::finish($trip, $day, …)              // writes the freight of every load that is not in the books yet
 *     Trips::reopen / cancel                     // with a reason
 *     Trips::lock($trip)                         // first step of every change of the trip, its loads or its money
 *
 * Loads and money: Loads, TripBook, TripCosts, RoadMoney. Added by hand
 * (batch 24).
 */
final class Trips
{
    /** Fresh and locked, with its operation; call it inside a transaction, before anything else is locked. */
    public static function lock(Trip $trip): Trip
    {
        $operation = Operation::query()->withoutGlobalScope('business')->whereKey($trip->getKey())->lockForUpdate()->firstOrFail();

        return Trip::query()->withoutGlobalScope('business')->whereKey($trip->getKey())->lockForUpdate()->with('asset')->firstOrFail()->setRelation('operation', $operation);
    }

    /**
     * @param  array<string, mixed>  $data  kind, asset_id, driver_id, helper, route_from, route_to, from_on, to_on, odometer_out, note, key; load (Loads::put) or null; road (amount, account_id) or null; started (bool)
     *
     * @throws TripException and what the books or the meter refuse
     */
    public static function create(Business $business, array $data, string $userId): Trip
    {
        $key = strtolower((string) $data['key']);

        if (! Str::isUuid($key)) {
            throw new TripException('form');
        }

        return DB::transaction(function () use ($business, $data, $key, $userId) {
            // The same row the number of the trip is made under: a form sent twice waits here and finds the first trip.
            $business = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $before = Trip::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first();

            if ($before !== null) {
                return $before;
            }

            $vehicle = self::vehicle($business, (string) $data['asset_id']);
            [$from, $to] = self::days($data);
            $driver = self::driver($business, $data['driver_id'] ?? null) ?? self::onDuty($vehicle, $from);

            $operation = Operations::create($business, Operation::TRIP, ['title' => self::title($data, $vehicle), 'planned_start_on' => $from, 'planned_end_on' => $to, 'asset_id' => $vehicle->getKey()], $userId);
            $trip = new Trip;
            $trip->forceFill(['operation_id' => $operation->getKey(), 'business_id' => $business->getKey(), 'asset_id' => $vehicle->getKey(), 'state' => Trip::PLANNED, 'kind' => $data['kind'], 'driver_id' => $driver?->getKey(),
                'form_key' => $key, 'created_by' => $userId, 'from_on' => $from, 'to_on' => $to] + self::words($data))->save();
            $trip->setRelation('operation', $operation)->setRelation('asset', $vehicle);
            Audit::record('transport.trip.trip.created', $operation, summary: __('trips.audit.created', ['trip' => $operation->optionLabel()], 'bn'), business: $business);

            if (($data['load'] ?? null) !== null) {
                Loads::put($trip, null, $data['load'], $userId);
            }

            if (($data['odometer_out'] ?? null) !== null) {
                self::meter($trip, 'out', $from, (float) $data['odometer_out'], $userId);
            }

            if (! empty($data['started'])) {
                self::start($trip, $from, null, $userId);
            }

            if (($data['road'] ?? null) !== null) {
                RoadMoney::give($trip, ['day' => min($from, TripSettings::today())] + $data['road'], $userId);
            }

            return $trip->refresh();
        });
    }

    /**
     * What was written at the start is changed while the trip is not over.
     *
     * @param  array<string, mixed>  $data  as create() without load, road and started
     *
     * @throws TripException state, vehicle_money and as create()
     */
    public static function change(Trip $trip, array $data, string $userId): Trip
    {
        return DB::transaction(function () use ($trip, $data, $userId) {
            $row = self::in($trip, Trip::PLANNED, Trip::ACTIVE);
            $business = Business::query()->findOrFail($row->business_id);
            $vehicle = (string) $data['asset_id'] === (string) $row->asset_id ? $row->asset : self::vehicle($business, (string) $data['asset_id']);
            [$from, $to] = self::days($data);

            if (! $vehicle->is($row->asset)) {
                if (self::hasMoney($row)) {
                    throw new TripException('vehicle_money', [], 'asset_id');
                }

                // The km stand on the meter of the other vehicle.
                self::meter($row, 'out', $from, null, $userId);
            }

            if ($row->state === Trip::ACTIVE && $from > TripSettings::today()) {
                throw new TripException('future', [], 'from_on');
            }

            $kind = $data['kind'] ?? $row->kind;

            if ($kind !== $row->kind && ($row->entries()->exists() || $row->loads()->exists())) {
                throw new TripException('kind_used', [], 'kind');
            }

            $driver = ! blank($data['driver_id'] ?? null) && (string) $data['driver_id'] === (string) $row->driver_id ? $row->driver : self::driver($business, $data['driver_id'] ?? null);
            $before = self::facts($row);
            $row->forceFill(['asset_id' => $vehicle->getKey(), 'driver_id' => $driver?->getKey(), 'kind' => $kind, 'from_on' => $from, 'to_on' => $to] + self::words($data))->save();
            $row->setRelation('asset', $vehicle);
            $row->unsetRelation('driver');
            $row->operation->forceFill(['title' => self::title($data, $vehicle), 'asset_id' => $vehicle->getKey(), 'starts_on' => $from, 'planned_end_on' => $to] + ($row->state === Trip::PLANNED ? ['planned_start_on' => $from] : []))->save();
            self::meter($row, 'out', $from, isset($data['odometer_out']) ? (float) $data['odometer_out'] : null, $userId);
            $changes = Audit::compare($before, self::facts($row->refresh()));

            if ($changes !== []) {
                Audit::record('transport.trip.trip.updated', $row->operation, summary: __('trips.audit.updated', ['trip' => $row->operation->optionLabel()], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /** It went. @throws TripException state, future */
    public static function start(Trip $trip, string $day, ?float $odometer, string $userId): Trip
    {
        return DB::transaction(function () use ($trip, $day, $odometer, $userId) {
            $row = self::in($trip, Trip::PLANNED);
            self::notAhead($day);
            Operations::transition($row->operation, Trip::ACTIVE, $day);
            $row->forceFill(['state' => Trip::ACTIVE, 'from_on' => $day, 'to_on' => $row->to_on !== null && $row->to_on->toDateString() < $day ? null : $row->to_on])->save();

            if ($odometer !== null) {
                self::meter($row, 'out', $day, $odometer, $userId);
            }

            return $row;
        });
    }

    /**
     * It is over. A trip written afterwards goes from planned to finished in
     * one step. The freight of every load that is not in the books yet is
     * written with the day of the end.
     *
     * @param  array{odometer_in?: ?float, fuel_litres?: ?float, weights?: array<string, string>}  $data  weights = unloaded, by load
     * @return int how many freights were written
     *
     * @throws TripException state, future, before_start, odometer, load_weight
     */
    public static function finish(Trip $trip, string $day, array $data, string $userId): int
    {
        return DB::transaction(function () use ($trip, $day, $data, $userId) {
            $row = self::in($trip, Trip::PLANNED, Trip::ACTIVE);
            self::notAhead($day);
            $from = $row->from_on->toDateString();

            if ($day < $from) {
                throw new TripException('before_start', ['day' => Display::date($row->from_on)], 'day');
            }

            if ($row->state === Trip::PLANNED) {
                self::start($row, $from, null, $userId);
                $row = self::lock($row);
            }

            Loads::unload($row, (array) ($data['weights'] ?? []));
            $in = $data['odometer_in'] ?? null;

            if ($in !== null && $row->odometer_out !== null && $in < $row->odometer_out) {
                throw new TripException('odometer', ['km' => Display::quantity($row->odometer_out)], 'odometer_in');
            }

            Operations::transition($row->operation, Trip::COMPLETED, $day);
            $row->forceFill(['state' => Trip::COMPLETED, 'to_on' => $day, 'fuel_litres' => $data['fuel_litres'] ?? null])->save();
            self::meter($row, 'in', $day, $in, $userId);

            return TripBook::freights($row, $day, $userId);
        });
    }

    /** It is not over yet after all; what is in the books stays there. @throws TripException state */
    public static function reopen(Trip $trip, string $reason, string $userId): Trip
    {
        return DB::transaction(function () use ($trip, $reason, $userId) {
            $row = self::in($trip, Trip::COMPLETED);
            Operations::transition($row->operation, Trip::ACTIVE, null, $reason);
            self::meter($row, 'in', $row->to_on->toDateString(), null, $userId);
            $row->forceFill(['state' => Trip::ACTIVE, 'to_on' => null])->save();

            return $row;
        });
    }

    /** It is off. What the road already cost stays in the books; money of customers has to go back first. @throws TripException state, cancel_money */
    public static function cancel(Trip $trip, string $reason, string $userId): Trip
    {
        return DB::transaction(function () use ($trip, $reason) {
            $row = self::in($trip, Trip::PLANNED, Trip::ACTIVE);
            $money = TripMoney::of((string) $row->business_id, (string) $row->getKey());

            if ($money['freight'] !== 0 || $money['owed'] !== 0) {
                throw new TripException('cancel_money', [], 'reason');
            }

            Operations::transition($row->operation, Trip::CANCELLED, TripSettings::today(), $reason);
            $row->forceFill(['state' => Trip::CANCELLED])->save();

            return $row;
        });
    }

    // ------------------------------------------------------------------ steps

    /** Locked and in a state this step needs. @throws TripException state */
    public static function in(Trip $trip, string ...$states): Trip
    {
        $row = self::lock($trip);

        if (! in_array($row->state, $states, true)) {
            throw new TripException('state', ['state' => __('trips.states.'.$row->state)]);
        }

        return $row;
    }

    /** Is there a voucher of it that stands? */
    public static function hasMoney(Trip $trip): bool
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $trip->business_id)->where('operation_id', $trip->getKey())->where('status', Voucher::POSTED)->exists();
    }

    /** "ঢাকা" and "চট্টগ্রাম" of two trips are one route, however they were typed. */
    public static function routeKey(string $from, string $to): string
    {
        $flat = fn (string $s) => (string) preg_replace('/\s+/u', ' ', mb_strtolower(trim($s)));

        return $flat($from).'|'.$flat($to);
    }

    /** Who has the vehicle by the duty list; a day duty or the only one. */
    public static function onDuty(Asset $vehicle, string $day): ?Driver
    {
        $duty = Duties::on((string) $vehicle->business_id, $day)->filter(fn (VehicleDuty $d) => (string) $d->asset_id === (string) $vehicle->getKey())->sortBy(fn (VehicleDuty $d) => $d->shift === 'night' ? 1 : 0)->first();

        return $duty?->driver;
    }

    private static function vehicle(Business $business, string $id): Asset
    {
        return (Str::isUuid($id) ? Vehicles::query($business)->find($id) : null) ?? throw new TripException('vehicle', [], 'asset_id');
    }

    private static function driver(Business $business, ?string $id): ?Driver
    {
        if (blank($id)) {
            return null;
        }

        return (Str::isUuid($id) ? Driver::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->find($id) : null) ?? throw new TripException('driver', [], 'driver_id');
    }

    /** @param array<string, mixed> $data @return array{0: string, 1: ?string} */
    private static function days(array $data): array
    {
        $from = (string) $data['from_on'];
        $to = blank($data['to_on'] ?? null) ? null : (string) $data['to_on'];
        $today = CarbonImmutable::parse(TripSettings::today());

        if ($from > $today->addDays((int) TripSettings::get('ahead_days'))->toDateString() || $from < $today->subDays((int) TripSettings::get('back_days'))->toDateString()) {
            throw new TripException('day_far', [], 'from_on');
        }

        if ($to !== null && $to < $from) {
            throw new TripException('days', [], 'to_on');
        }

        if (! empty($data['started']) && $from > $today->toDateString()) {
            throw new TripException('future', [], 'from_on');
        }

        return [$from, $to];
    }

    private static function notAhead(string $day): void
    {
        if ($day > TripSettings::today()) {
            throw new TripException('future', [], 'day');
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $text = fn (string $key) => blank($data[$key] ?? null) ? null : trim((string) $data[$key]);

        return ['helper' => $text('helper'), 'route_from' => (string) $text('route_from'), 'route_to' => (string) $text('route_to'), 'route_key' => self::routeKey((string) $data['route_from'], (string) $data['route_to']), 'note' => $text('note')];
    }

    /** @param array<string, mixed> $data */
    private static function title(array $data, Asset $vehicle): string
    {
        return mb_substr(trim((string) $data['route_from']).' → '.trim((string) $data['route_to']).', '.Vehicles::label($vehicle), 0, 150);
    }

    /** @return array<string, mixed> for the change log */
    private static function facts(Trip $trip): array
    {
        return ['vehicle' => $trip->asset?->code, 'driver_id' => $trip->driver_id, 'kind' => $trip->kind, 'route' => $trip->route_from.' → '.$trip->route_to, 'from_on' => $trip->from_on->toDateString(), 'to_on' => $trip->to_on?->toDateString(), 'odometer_out' => $trip->odometer_out];
    }

    /** The km of the way out or back, on the trip and on the meter of the vehicle; another value takes the old one away, null only takes it away. */
    private static function meter(Trip $trip, string $side, string $day, ?float $value, string $userId): void
    {
        [$column, $link] = ['odometer_'.$side, $side.'_reading_id'];
        $old = $trip->{$link} === null ? null : AssetReading::query()->withoutGlobalScope('business')->with('asset')->find($trip->{$link});

        if ($old !== null && $old->cancelled_at === null) {
            if ($value !== null && (float) $old->value === round($value, 1) && $old->read_on->toDateString() === $day && (string) $old->asset_id === (string) $trip->asset_id) {
                return;
            }

            Readings::cancel($old, __('trips.meter_changed', [], 'bn'), $userId);
        }

        $reading = $value === null ? null : Readings::write($trip->asset, 'km', $day, $value, $userId, 'trip', field: $column);
        $trip->forceFill([$column => $value === null ? null : round($value, 1), $link => $reading?->getKey()])->save();
    }
}
