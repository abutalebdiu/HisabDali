<?php

namespace App\Modules\Drivers\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Vehicles\Support\VehiclePapers;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vehicles\Support\VehicleSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M37.03 The only writer of vehicle_duties, and who drives what on a day.
 *
 *  - A vehicle has one driver per shift and day, a driver one vehicle;
 *    a whole day is both shifts, and a night that is not over yet blocks
 *    the morning after it (DutyMath). Checked while the vehicles and
 *    drivers are locked, always in that order, so two presses at once
 *    cannot both pass.
 *  - A change from a day on ends the old row the day before and starts a
 *    new one, so what was true before stays readable.
 *  - A substitute stands in for one duty on some days; the regular driver
 *    is off then. When the regular duty ends, so does the substitute.
 *  - Papers that are over are said, not refused, unless the owner wants it
 *    so (/panel/vehicle_papers/settings).
 *
 * Added by hand (batch 21).
 */
final class Duties
{
    /**
     * Every duty that counts on this day: a substitute instead of the one
     * he stands in for. With vehicle and driver (and his party) loaded, by
     * the vehicle's code, then shift.
     *
     * @return Collection<int, VehicleDuty>
     */
    public static function on(string $businessId, string $day): Collection
    {
        return self::counting(self::rows($businessId, $day, $day), $day);
    }

    /** Duties per day of a span, read once. @return array<string, Collection<int, VehicleDuty>> day => duties */
    public static function week(string $businessId, string $from, string $to): array
    {
        $rows = self::rows($businessId, $from, $to);
        $out = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $out[$day->toDateString()] = self::counting($rows, $day->toDateString());
        }

        return $out;
    }

    /** What is not right with the papers for driving this vehicle on this day; words for people. @return list<string> */
    public static function warnings(Asset $vehicle, ?Driver $driver, string $day): array
    {
        $business = $vehicle->business ?? Business::query()->findOrFail($vehicle->business_id);

        return self::check($business, [['a' => $vehicle, 'd' => $driver]], $day)[0];
    }

    /** The same for a whole list with one query. @param iterable<VehicleDuty> $duties with vehicle and driver @return array<string, list<string>> duty id => words */
    public static function warningsOf(Business $business, iterable $duties, string $day): array
    {
        $duties = collect($duties)->values();
        $words = self::check($business, $duties->map(fn (VehicleDuty $d) => ['a' => $d->vehicle, 'd' => $d->driver])->all(), $day);

        return $duties->mapWithKeys(fn (VehicleDuty $d, int $i) => [(string) $d->getKey() => $words[$i]])->all();
    }

    /**
     * @param  array<string, mixed>  $data  asset_id, driver_id, shift, starts_at, ends_at, weekdays, from_on, to_on, note
     *
     * @throws DriverException clash_vehicle, clash_driver, vehicle, driver_left, before_joined, papers, once
     */
    public static function give(Business $business, array $data, string $userId): VehicleDuty
    {
        return self::locked($business, [$data['asset_id']], [$data['driver_id']], function (Collection $vehicles, Collection $drivers) use ($business, $data, $userId) {
            $duty = self::write($business, $vehicles[$data['asset_id']] ?? null, $drivers[$data['driver_id']] ?? null, $data, $userId);
            self::log('given', $duty);

            return $duty;
        });
    }

    /**
     * Another driver, vehicle, shift or days from this day on.
     *
     * @param  array<string, mixed>  $data  as give(); from_on is the first day of the change
     *
     * @throws DriverException as give(), and substitute, over
     */
    public static function change(VehicleDuty $duty, array $data, string $userId): VehicleDuty
    {
        $business = Business::query()->findOrFail($duty->business_id);

        return self::locked($business, [$duty->asset_id, $data['asset_id']], [$duty->driver_id, $data['driver_id']], function (Collection $vehicles, Collection $drivers) use ($business, $duty, $data, $userId) {
            $old = self::fresh($duty);
            $from = (string) $data['from_on'];

            if ($old->is_substitute) {
                throw DriverException::duty('substitute');
            }

            if ($old->to_on !== null && $from > $old->to_on->toDateString()) {
                throw DriverException::duty('over', ['day' => Display::date($old->to_on)], 'from_on');
            }

            $label = $old->auditLabel();
            self::cut($old, CarbonImmutable::parse($from)->subDay()->toDateString());
            $new = self::write($business, $vehicles[$data['asset_id']] ?? null, $drivers[$data['driver_id']] ?? null, ['from_on' => $from] + $data, $userId);
            self::log('changed', $new, ['before' => $label]);

            return $new;
        });
    }

    /** This is the last day of the duty; before its first day it is taken away altogether. @throws DriverException over */
    public static function end(VehicleDuty $duty, string $lastDay): void
    {
        $business = Business::query()->findOrFail($duty->business_id);

        self::locked($business, [$duty->asset_id], array_filter([$duty->driver_id, $duty->replaces?->driver_id]), function () use ($duty, $lastDay) {
            $row = self::fresh($duty);

            if ($row->to_on !== null && $lastDay > $row->to_on->toDateString()) {
                throw DriverException::duty('over', ['day' => Display::date($row->to_on)], 'day');
            }

            self::log($lastDay < $row->from_on->toDateString() ? 'removed' : 'ended', $row, ['day' => $lastDay]);
            self::cut($row, $lastDay);

            // The regular driver is back on those days; he may have been given another vehicle for them.
            if ($row->is_substitute && ($regular = $row->replaces()->with(['vehicle', 'driver.party'])->first()) !== null) {
                self::refuseClash($regular);
            }
        });
    }

    /**
     * Somebody else drives from a day to a day; the regular driver is off.
     *
     * @throws DriverException substitute, same_driver, outside, too_long, no_day, clash_driver, clash_vehicle, driver_left, papers
     */
    public static function substitute(VehicleDuty $regular, string $driverId, string $from, string $to, ?string $note, string $userId): VehicleDuty
    {
        $business = Business::query()->findOrFail($regular->business_id);

        return self::locked($business, [$regular->asset_id], [$regular->driver_id, $driverId], function (Collection $vehicles, Collection $drivers) use ($business, $regular, $driverId, $from, $to, $note, $userId) {
            $row = self::fresh($regular);

            if ($row->is_substitute) {
                throw DriverException::duty('substitute', [], 'driver_id');
            }

            if ($driverId === (string) $row->driver_id) {
                throw DriverException::duty('same_driver', [], 'driver_id');
            }

            if ($from < $row->from_on->toDateString() || ($row->to_on !== null && $to > $row->to_on->toDateString())) {
                throw DriverException::duty('outside', ['from' => Display::date($row->from_on), 'to' => $row->to_on === null ? __('vehicle_duties.no_end') : Display::date($row->to_on)], 'from_on');
            }

            $most = (int) VehicleSettings::get('substitute_days');

            if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1 > $most) {
                throw DriverException::duty('too_long', ['days' => Display::number($most)], 'to_on');
            }

            $days = collect(range(0, (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to))))->map(fn (int $n) => CarbonImmutable::parse($from)->addDays($n)->toDateString());

            if ($days->contains(fn (string $day) => DutyMath::counts(self::plain($row), $day)) === false) {
                throw DriverException::duty('no_day', [], 'from_on');
            }

            $duty = self::write($business, $vehicles[$row->asset_id] ?? null, $drivers[$driverId] ?? null, [
                'shift' => $row->shift, 'starts_at' => $row->clock('starts_at'), 'ends_at' => $row->clock('ends_at'), 'weekdays' => $row->weekdays, 'from_on' => $from, 'to_on' => $to, 'note' => $note,
            ], $userId, $row);
            self::log('substitute', $duty, ['for' => $row->auditLabel(), 'to' => $to]);

            return $duty;
        });
    }

    /** A driver leaves: this is his last day. Call it with his row locked, inside a transaction. @return int duties that ended */
    public static function driverGone(Driver $driver, string $lastDay): int
    {
        return self::gone(VehicleDuty::query()->withoutGlobalScope('business')->where('driver_id', $driver->getKey()), $lastDay);
    }

    /** A vehicle is sold or closed: this is its last day. Called by AssetRegister::changeStatus, inside its transaction. */
    public static function vehicleGone(Asset $vehicle, string $lastDay): int
    {
        return $vehicle->asset_type !== Vehicles::TYPE ? 0 : self::gone(VehicleDuty::query()->withoutGlobalScope('business')->where('asset_id', $vehicle->getKey()), $lastDay);
    }

    /** Hours a shift has when nobody wrote them; a whole day has none. @return array{0: ?string, 1: ?string} */
    public static function hours(Business $business, string $shift): array
    {
        $settings = VehicleSettings::of($business);

        return $shift === VehicleDuty::FULL ? [null, null] : [$settings[$shift.'_from'], $settings[$shift.'_to']];
    }

    /** Duties with a day in the span, substitutes before the ones they stand in for (counting() needs both). @return Collection<int, VehicleDuty> */
    private static function rows(string $businessId, string $from, string $to): Collection
    {
        return VehicleDuty::query()->withoutGlobalScope('business')->where('business_id', $businessId)->between($from, $to)->with(['vehicle', 'driver.party'])->get();
    }

    /** @param Collection<int, VehicleDuty> $rows @return Collection<int, VehicleDuty> */
    private static function counting(Collection $rows, string $day): Collection
    {
        $plain = $rows->filter(fn (VehicleDuty $d) => DutyMath::counts(self::plain($d), $day));
        $replaced = $plain->pluck('replaces_id')->filter()->all();
        $order = array_flip(VehicleDuty::SHIFTS);

        return $plain->reject(fn (VehicleDuty $d) => in_array($d->getKey(), $replaced, true))
            ->sortBy(fn (VehicleDuty $d) => [(string) $d->vehicle?->code, $order[$d->shift], (string) $d->getKey()])->values();
    }

    /** @param list<array{a: ?Asset, d: ?Driver}> $pairs @return list<list<string>> */
    private static function check(Business $business, array $pairs, string $day): array
    {
        $vehicles = collect($pairs)->pluck('a')->filter()->unique(fn (Asset $a) => $a->getKey());
        $papers = VehiclePapers::states($business, $vehicles, $day);
        $out = [];

        foreach ($pairs as ['a' => $vehicle, 'd' => $driver]) {
            $words = [];
            $fitness = $vehicle === null ? null : $papers[(string) $vehicle->getKey()]['fitness'];

            if ($fitness !== null && $fitness['needed'] && $fitness['state'] === 'over') {
                $words[] = (string) __('vehicle_duties.warn.fitness_over', ['name' => Vehicles::label($vehicle), 'day' => Display::date($fitness['document']->expires_on)]);
            }

            if ($vehicle !== null && $driver !== null && in_array(VehicleSettings::LICENCE, VehicleSettings::needs($business, Vehicles::kindOf($vehicle)), true)) {
                if (! $driver->hasLicence()) {
                    $words[] = (string) __('vehicle_duties.warn.licence_none', ['name' => $driver->displayName()]);
                } elseif ($driver->licence_ends_on !== null && $driver->licence_ends_on->toDateString() < $day) {
                    $words[] = (string) __('vehicle_duties.warn.licence_over', ['name' => $driver->displayName(), 'day' => Display::date($driver->licence_ends_on)]);
                }
            }

            $out[] = $words;
        }

        return $out;
    }

    /** @param array<string, mixed> $data */
    private static function write(Business $business, ?Asset $vehicle, ?Driver $driver, array $data, string $userId, ?VehicleDuty $replaces = null): VehicleDuty
    {
        if ($vehicle === null || $vehicle->asset_type !== Vehicles::TYPE || ! $vehicle->isActive()) {
            throw DriverException::duty('vehicle');
        }

        if ($driver === null || $driver->isLeft()) {
            throw DriverException::duty('driver_left', ['name' => $driver?->displayName() ?? ''], 'driver_id');
        }

        if ($data['from_on'] < $driver->joined_on->toDateString()) {
            throw DriverException::duty('before_joined', ['name' => $driver->displayName(), 'day' => Display::date($driver->joined_on)], 'from_on');
        }

        $days = array_values(array_unique(array_map('intval', (array) ($data['weekdays'] ?? []))));
        sort($days);
        $hours = blank($data['starts_at'] ?? null) || blank($data['ends_at'] ?? null) ? self::hours($business, $data['shift']) : [$data['starts_at'], $data['ends_at']];
        $duty = new VehicleDuty;
        $duty->forceFill([
            'business_id' => $business->getKey(), 'asset_id' => $vehicle->getKey(), 'driver_id' => $driver->getKey(), 'shift' => $data['shift'],
            'starts_at' => $hours[0], 'ends_at' => $hours[1], 'weekdays' => $days === [] || count($days) === 7 ? null : $days, 'from_on' => $data['from_on'], 'to_on' => $data['to_on'] ?? null,
            'is_substitute' => $replaces !== null, 'replaces_id' => $replaces?->getKey(), 'note' => $data['note'] ?? null, 'created_by' => $userId,
        ]);
        $duty->setRelation('vehicle', $vehicle)->setRelation('driver', $driver);
        self::refuseClash($duty);

        if (VehicleSettings::of($business)['refuse_over'] && ($words = self::warnings($vehicle, $driver, max($duty->from_on->toDateString(), Drivers::today()))) !== []) {
            throw DriverException::duty('papers', ['why' => implode(' ', $words)], 'driver_id');
        }

        try {
            DB::transaction(fn () => $duty->save());
        } catch (UniqueConstraintViolationException) {
            throw DriverException::duty('once', [], 'from_on');
        }

        return $duty;
    }

    /** @throws DriverException clash_vehicle, clash_driver */
    private static function refuseClash(VehicleDuty $new): void
    {
        $others = VehicleDuty::query()->withoutGlobalScope('business')->where('business_id', $new->business_id)
            ->where(fn ($q) => $q->where('asset_id', $new->asset_id)->orWhere('driver_id', $new->driver_id))
            // One day more on both sides: a night runs into the next morning.
            ->between($new->from_on->copy()->subDay()->toDateString(), $new->to_on?->copy()->addDay()->toDateString())
            ->when($new->exists, fn ($q) => $q->whereKeyNot($new->getKey())->where(fn ($s) => $s->whereNull('replaces_id')->orWhere('replaces_id', '!=', $new->getKey())))
            ->with(['vehicle', 'driver.party', 'substitutes'])->get();
        $off = fn (VehicleDuty $d) => $d->substitutes->map(fn (VehicleDuty $s) => [$s->from_on->toDateString(), $s->to_on->toDateString()])->all();
        $mine = ['off' => $new->exists ? $off($new->load('substitutes')) : []] + self::plain($new);

        foreach ($others as $other) {
            $theirs = ['off' => $off($other)] + self::plain($other);

            if ($new->replaces_id !== null && (string) $new->replaces_id === (string) $other->getKey()) {
                $theirs['off'][] = [$mine['from'], $mine['to']];
            }

            if (($day = DutyMath::clash($mine, $theirs)) === null) {
                continue;
            }

            $values = ['day' => Display::date(CarbonImmutable::parse($day)), 'vehicle' => Vehicles::label($other->vehicle), 'driver' => $other->driver->displayName(), 'shift' => __('vehicle_duties.shifts.'.$other->shift)];

            throw (string) $other->asset_id === (string) $new->asset_id
                ? DriverException::duty('clash_vehicle', $values, $new->is_substitute ? 'from_on' : 'asset_id')
                : DriverException::duty('clash_driver', $values, 'driver_id');
        }
    }

    /** @return array<string, mixed> as DutyMath takes it */
    private static function plain(VehicleDuty $duty): array
    {
        return ['from' => $duty->from_on->toDateString(), 'to' => $duty->to_on?->toDateString(), 'weekdays' => $duty->weekdays, 'shift' => $duty->shift, 'starts' => $duty->clock('starts_at'), 'ends' => $duty->clock('ends_at'), 'off' => []];
    }

    /** The last day of a row and of those who stand in for it; what would start later goes. */
    private static function cut(VehicleDuty $duty, string $lastDay): void
    {
        foreach ([...$duty->substitutes()->get(), $duty] as $row) {
            if ($row->from_on->toDateString() > $lastDay) {
                $row->delete();
            } elseif ($row->to_on === null || $row->to_on->toDateString() > $lastDay) {
                $row->forceFill(['to_on' => $lastDay])->save();
            }
        }
    }

    private static function gone(\Illuminate\Database\Eloquent\Builder $duties, string $lastDay): int
    {
        $rows = $duties->where(fn ($q) => $q->whereNull('to_on')->orWhere('to_on', '>', $lastDay))->with(['vehicle', 'driver.party'])->orderBy('id')->lockForUpdate()->get();

        foreach ($rows as $row) {
            // A substitute goes with the duty he stood in for, which may be in this list too.
            if (VehicleDuty::query()->withoutGlobalScope('business')->whereKey($row->getKey())->exists()) {
                self::log('ended', $row, ['day' => $lastDay]);
                self::cut($row, $lastDay);
            }
        }

        return $rows->count();
    }

    private static function fresh(VehicleDuty $duty): VehicleDuty
    {
        return VehicleDuty::query()->withoutGlobalScope('business')->whereKey($duty->getKey())->with(['vehicle', 'driver.party'])->lockForUpdate()->first() ?? throw DriverException::duty('gone');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, VehicleDuty $duty, array $meta = []): void
    {
        Audit::record('transport.duty.'.$what, $duty, summary: __('vehicle_duties.audit.'.$what, ['name' => $duty->auditLabel()], 'bn'),
            meta: $meta + ['shift' => $duty->shift, 'from' => $duty->from_on->toDateString()], business: (string) $duty->business_id);
    }

    /**
     * The vehicles, then the drivers, locked in the order of their ids.
     *
     * @param  list<string>  $vehicleIds
     * @param  list<string>  $driverIds
     */
    private static function locked(Business $business, array $vehicleIds, array $driverIds, \Closure $do): mixed
    {
        return DB::transaction(function () use ($business, $vehicleIds, $driverIds, $do) {
            $vehicles = Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(array_unique($vehicleIds))->orderBy('id')->lockForUpdate()->get()->keyBy(fn (Asset $a) => (string) $a->getKey());
            $drivers = Driver::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(array_unique($driverIds))->with('party')->orderBy('id')->lockForUpdate()->get()->keyBy(fn (Driver $d) => (string) $d->getKey());

            return $do($vehicles, $drivers);
        });
    }
}
