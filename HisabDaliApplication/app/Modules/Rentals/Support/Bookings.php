<?php

namespace App\Modules\Rentals\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Operation;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\Operations;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M39.01 Bookings of vehicles: made, changed before the vehicle went out,
 * made longer while it is out, and called off. The time is checked while the
 * vehicle's row is locked (VehicleDays), so a vehicle is never booked twice.
 *
 * Licence and NID of a customer who drives himself are not kept: only that
 * somebody of the business looked at them, who and when. Added by hand
 * (batch 24).
 */
final class Bookings
{
    /**
     * A new booking. The same form sent twice gives the first one back.
     *
     * @param  array<string, mixed>  $data  asset_id, from_at, to_at (CarbonImmutable), unit, units (null = worked out), rate_paisa, km_included, extra_km_paisa, extra_hour_paisa,
     *                                      with_driver, driver_id, papers_seen, fuel_by, advance_asked_paisa, deposit_asked_paisa, pickup, destination, note,
     *                                      party_id or name and mobile, same_person, key
     *
     * @throws RentalException
     */
    public static function make(Business $business, array $data, ?string $userId): Rental
    {
        $key = self::key($data['key'] ?? null);
        $data = self::utc($data);

        return DB::transaction(function () use ($business, $data, $userId, $key) {
            // The vehicle first: the second of two presses waits here and then sees the first one.
            $vehicle = self::vehicle($business, (string) $data['asset_id']);
            $before = Rental::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first();

            if ($before !== null) {
                return $before;
            }

            self::freeOrFail($business, $vehicle, $data['from_at'], $data['to_at'], null);
            $party = self::customer($business, $data);
            $values = self::agreed($business, $data, $userId);
            $operation = Operations::create($business, Operation::RENTAL, [
                'title' => self::title($vehicle, $party), 'planned_start_on' => Rentals::day($data['from_at']), 'planned_end_on' => Rentals::day($data['to_at']),
                'asset_id' => $vehicle->getKey(), 'party_id' => $party->getKey(), 'planned_amount_paisa' => $values['rent_paisa'],
            ], $userId);
            $rental = new Rental;
            $rental->forceFill($values + ['operation_id' => $operation->getKey(), 'business_id' => $business->getKey(), 'asset_id' => $vehicle->getKey(), 'party_id' => $party->getKey(), 'state' => Rental::PLANNED, 'form_key' => $key, 'created_by' => $userId])->save();
            $rental->setRelation('operation', $operation)->setRelation('asset', $vehicle)->setRelation('party', $party);
            Audit::record('transport.rental.booking.created', $operation, summary: __('rentals.audit.created', ['code' => $operation->code, 'vehicle' => Vehicles::label($vehicle), 'time' => RentalWords::span($rental->from_at, $rental->to_at)], 'bn'), meta: ['rent_paisa' => $rental->rent_paisa], business: $business);

            return $rental;
        });
    }

    /** Time, vehicle, customer or rate changed before it went out. @param array<string, mixed> $data as make() @throws RentalException */
    public static function change(Rental $rental, array $data, ?string $userId): Rental
    {
        $data = self::utc($data);

        return DB::transaction(function () use ($rental, $data, $userId) {
            $row = Rentals::in($rental, Rental::PLANNED);
            $business = Business::query()->findOrFail($row->business_id);
            $vehicle = self::vehicle($business, (string) $data['asset_id'], (string) $row->asset_id);
            self::freeOrFail($business, $vehicle, $data['from_at'], $data['to_at'], (string) $row->getKey());
            $party = self::customer($business, $data, (string) $row->party_id);

            // Money is written on the customer: with another one the books would name the wrong person.
            if ((string) $party->getKey() !== (string) $row->party_id && RentalBooks::live($row)->exists()) {
                throw new RentalException('customer_money', ['name' => $row->party->name], 'mobile');
            }

            $values = self::agreed($business, $data, $userId, $row);
            $charges = $row->charges()->get()->sum(fn ($c) => $c->signed());

            if ($values['rent_paisa'] + $charges < 0) {
                throw new RentalException('discount_whole', ['amount' => Money::show($values['rent_paisa'])], 'rate');
            }

            $moved = ! $row->from_at->equalTo($data['from_at']);
            $row->forceFill($values + ['asset_id' => $vehicle->getKey(), 'party_id' => $party->getKey()] + ($moved ? ['reminded_at' => null] : []))->save();
            // Places and notes are said to have changed on the page only: no address goes into the log.
            $changes = Audit::diff($row, ['pickup', 'destination', 'note', 'papers_seen_at', 'papers_seen_by', 'reminded_at']);
            self::follow($row, $vehicle, $party);

            if ($changes !== []) {
                Audit::record('transport.rental.booking.updated', $row->operation, summary: __('rentals.audit.changed', ['code' => $row->code()], 'bn'), changes: $changes, business: $business);
            }

            return $row->setRelation('asset', $vehicle)->setRelation('party', $party);
        });
    }

    /**
     * Longer while the vehicle is out. Without a rent it goes on at the
     * agreed rate; km that are in the price grow with the time.
     *
     * @throws RentalException state, not_longer, taken
     */
    public static function prolong(Rental $rental, CarbonImmutable $to, ?int $rent, ?int $km, ?string $userId): Rental
    {
        $to = $to->utc();

        return DB::transaction(function () use ($rental, $to, $rent, $km) {
            $row = Rentals::in($rental, Rental::ACTIVE);

            if ($to->lessThanOrEqualTo($row->to_at)) {
                throw new RentalException('not_longer', ['time' => RentalWords::time($row->to_at)], 'to_at');
            }

            $business = Business::query()->findOrFail($row->business_id);
            self::length($row->from_at, $to);
            VehicleDays::lock((string) $row->asset_id);
            // From the end of the old time on: what is out now is this rental itself.
            self::freeOrFail($business, $row->asset, $row->from_at, $to, (string) $row->getKey());
            $new = self::longer($row, $to);

            if ($rent !== null && $rent !== $new['rent_paisa']) {
                // Another sum was agreed: units x rate does not make it any more.
                $new = ['unit' => 'whole', 'units' => 1.0, 'rate_paisa' => $rent, 'rent_paisa' => $rent] + $new;
            }

            if ($new['rent_paisa'] <= 0) {
                throw new RentalException('rent', [], 'rent');
            }

            $row->forceFill(['to_at' => $to, 'km_included' => $km ?? $new['km_included'], 'late_told_at' => null] + $new)->save();
            $changes = Audit::diff($row);
            self::follow($row, $row->asset, $row->party);
            Audit::record('transport.rental.booking.prolonged', $row->operation, summary: __('rentals.audit.prolonged', ['code' => $row->code(), 'time' => RentalWords::time($to)], 'bn'), changes: $changes, business: $business);

            return $row;
        });
    }

    /** What a longer time makes by the agreed rate; a sum for the whole stays. @return array{unit: string, units: float, rate_paisa: int, rent_paisa: int, km_included: ?int} */
    public static function longer(Rental $rental, CarbonImmutable $to): array
    {
        $out = $rental->only(['unit', 'units', 'rate_paisa', 'rent_paisa', 'km_included']);

        if (in_array($rental->unit, ['hour', 'day'], true)) {
            // What was agreed (it may be less than the hours make) and what comes to it.
            $more = Rates::unitsOf($rental->unit, $rental->from_at, $to) - Rates::unitsOf($rental->unit, $rental->from_at, $rental->to_at);
            $out['units'] = $rental->units + max(0.0, $more);
            $out['rent_paisa'] = Rates::rent($out['units'], $rental->rate_paisa);
            $out['km_included'] = $rental->km_included === null ? null : (int) round($rental->km_included * $out['units'] / $rental->units);
        }

        return $out;
    }

    /**
     * Called off before the vehicle went out. Of the advance a part can be
     * kept (income, with a bill of its own); the rest and the whole deposit
     * go back, now or later (then the page of the rental keeps asking).
     *
     * @param  array{reason: string, keep: int, now: bool, account_id?: ?string, day: string, key: string}  $data
     *
     * @throws RentalException state, keep_more
     */
    public static function cancel(Rental $rental, array $data, ?string $userId): Rental
    {
        return DB::transaction(function () use ($rental, $data, $userId) {
            $row = Rentals::in($rental, Rental::PLANNED);
            $paid = RentalMoney::of($row)['paid'];

            if ($data['keep'] < 0 || $data['keep'] > $paid) {
                throw new RentalException('keep_more', ['amount' => Money::show(max(0, $paid))], 'keep');
            }

            Operations::transition($row->operation, Rental::CANCELLED, null, $data['reason']);
            Rentals::write($row, ['state' => Rental::CANCELLED]);

            if ($data['keep'] > 0) {
                RentalBooks::keep($row, $data['keep'], $data['day'], $data['key'], $userId);
            }

            if ($data['now']) {
                $money = RentalMoney::of($row);
                $money['owed'] < 0 && RentalBooks::refund($row, -$money['owed'], (string) ($data['account_id'] ?? ''), $data['day'], RentalBooks::keyFrom($data['key'], 'refund'), $userId);
                $money['deposit'] > 0 && RentalBooks::depositBack($row, 0, $money['deposit'], (string) ($data['account_id'] ?? ''), $data['day'], RentalBooks::keyFrom($data['key'], 'deposit'), $userId);
            }

            return $row;
        });
    }

    // ------------------------------------------------------------------ steps

    /** The columns hold the time in UTC, whatever clock the caller read. @param array<string, mixed> $data @return array<string, mixed> */
    private static function utc(array $data): array
    {
        return ['from_at' => $data['from_at']->utc(), 'to_at' => $data['to_at']->utc()] + $data;
    }

    /** What was agreed, checked. @return array<string, mixed> */
    private static function agreed(Business $business, array $data, ?string $userId, ?Rental $old = null): array
    {
        [$from, $to, $unit] = [$data['from_at'], $data['to_at'], (string) $data['unit']];
        self::length($from, $to);

        if ($old === null || ! $old->from_at->equalTo($from)) {
            if ($from->lessThan(CarbonImmutable::now()->subDays((int) RentalSettings::get('back_days')))) {
                throw new RentalException('long_ago', ['days' => Display::number((int) RentalSettings::get('back_days'))], 'from_at');
            }

            if ($from->greaterThan(CarbonImmutable::now()->addDays((int) RentalSettings::get('ahead_days')))) {
                throw new RentalException('far_ahead', ['days' => Display::number((int) RentalSettings::get('ahead_days'))], 'from_at');
            }
        }

        if (! in_array($unit, Rental::UNITS, true)) {
            throw new RentalException('unit', [], 'unit');
        }

        $units = in_array($unit, ['hour', 'day'], true) && ($data['units'] ?? null) !== null ? (float) $data['units'] : Rates::unitsOf($unit, $from, $to);
        $rate = (int) ($data['rate_paisa'] ?? 0);
        $rent = Rates::rent($units, $rate);

        if ($units <= 0 || $rent <= 0) {
            throw new RentalException('rent', [], 'rate');
        }

        $with = (bool) ($data['with_driver'] ?? false);
        $driver = $with && filled($data['driver_id'] ?? null) ? Driver::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['driver_id']) : null;

        if ($with && filled($data['driver_id'] ?? null) && ($driver === null || ($driver->isLeft() && (string) $driver->getKey() !== (string) $old?->driver_id))) {
            throw new RentalException('driver', [], 'driver_id');
        }

        // Who looked at licence and NID, and when: kept from the first time on.
        $seen = ! $with && ($data['papers_seen'] ?? false);

        return [
            'from_at' => $from, 'to_at' => $to, 'unit' => $unit, 'units' => $units, 'rate_paisa' => $rate, 'rent_paisa' => $rent,
            'km_included' => $data['km_included'] ?? null, 'extra_km_paisa' => $data['extra_km_paisa'] ?? null, 'extra_hour_paisa' => $data['extra_hour_paisa'] ?? null,
            'with_driver' => $with, 'driver_id' => $driver?->getKey(), 'fuel_by' => in_array($data['fuel_by'] ?? null, RentalSettings::FUEL_BY, true) ? $data['fuel_by'] : 'customer',
            'papers_seen_at' => $seen ? ($old?->papers_seen_at ?? now()) : null, 'papers_seen_by' => $seen ? ($old?->papers_seen_at !== null ? $old->papers_seen_by : $userId) : null,
            'advance_asked_paisa' => max(0, (int) ($data['advance_asked_paisa'] ?? 0)), 'deposit_asked_paisa' => max(0, (int) ($data['deposit_asked_paisa'] ?? 0)),
            'pickup' => self::text($data['pickup'] ?? null, 200), 'destination' => self::text($data['destination'] ?? null, 200), 'note' => self::text($data['note'] ?? null, 500),
        ];
    }

    private static function length(CarbonImmutable $from, CarbonImmutable $to): void
    {
        if ($to->lessThanOrEqualTo($from)) {
            throw new RentalException('time_order', [], 'to_at');
        }

        if ($from->addDays((int) RentalSettings::get('longest_days'))->lessThan($to)) {
            throw new RentalException('too_long', ['days' => Display::number((int) RentalSettings::get('longest_days'))], 'to_at');
        }
    }

    /** An own active vehicle, locked; the one a booking has already may have been put away since. */
    private static function vehicle(Business $business, string $assetId, ?string $had = null): Asset
    {
        $vehicle = Str::isUuid($assetId) ? Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($assetId)->lockForUpdate()->first() : null;

        if ($vehicle === null || $vehicle->asset_type !== Vehicles::TYPE || (! $vehicle->isActive() && $assetId !== $had)) {
            throw new RentalException('vehicle', [], 'asset_id');
        }

        return $vehicle;
    }

    /** @throws RentalException taken */
    private static function freeOrFail(Business $business, Asset $vehicle, CarbonImmutable $from, CarbonImmutable $to, ?string $exceptId): void
    {
        $gap = (int) RentalSettings::of($business)['gap_minutes'];
        $other = VehicleDays::clash((string) $vehicle->getKey(), $from, $to, $gap, $exceptId);

        if ($other !== null) {
            throw new RentalException($other->isLate() ? 'taken_late' : 'taken', ['vehicle' => Vehicles::label($vehicle), 'code' => Display::digits($other->code()), 'time' => RentalWords::span($other->from_at, $other->to_at), 'gap' => RentalWords::length($gap)], 'asset_id');
        }
    }

    /**
     * The customer: one picked, one with this mobile, or a new one. A mobile
     * that stands under another name is asked about once.
     */
    private static function customer(Business $business, array $data, ?string $had = null): Party
    {
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

        if (filled($data['party_id'] ?? null)) {
            $party = Str::isUuid($data['party_id']) ? $parties->when($data['party_id'] !== $had, fn ($q) => $q->where('status', Party::ACTIVE))->find($data['party_id']) : null;
            $party ?? throw new RentalException('customer', [], 'party_id');
        } else {
            [$name, $mobile] = [trim((string) ($data['name'] ?? '')), $data['mobile'] ?? null];

            if ($name === '' || blank($mobile)) {
                throw new RentalException('customer', [], 'name');
            }

            // Two bookings of a new customer at once make one party.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $party = Drivers::partyWith((string) $business->getKey(), $mobile);

            if ($party !== null && ! ($data['same_person'] ?? false) && self::flat($party->name) !== self::flat($name)) {
                throw new RentalException('same_person', ['name' => $party->name], 'same_person');
            }

            if ($party === null) {
                $party = new Party(['name' => mb_substr($name, 0, 100), 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('rentals.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            }
        }

        PartyRoles::open($party, 'customer');

        return $party;
    }

    /** The operation says the same as the rental. */
    private static function follow(Rental $row, Asset $vehicle, Party $party): void
    {
        $operation = $row->operation;
        $operation->forceFill(['title' => self::title($vehicle, $party), 'asset_id' => $vehicle->getKey(), 'party_id' => $party->getKey(), 'planned_end_on' => Rentals::day($row->to_at), 'planned_amount_paisa' => $row->rent_paisa]);

        if ($row->state === Rental::PLANNED) {
            $operation->forceFill(['planned_start_on' => Rentals::day($row->from_at), 'starts_on' => Rentals::day($row->from_at)]);
        }

        $operation->save();
    }

    private static function title(Asset $vehicle, Party $party): string
    {
        return mb_substr(Vehicles::label($vehicle).': '.$party->name, 0, 120);
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function flat(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[\s.\-]+/u', '', $name));
    }

    /** @throws RentalException form */
    public static function key(mixed $key): string
    {
        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new RentalException('form');
    }
}
