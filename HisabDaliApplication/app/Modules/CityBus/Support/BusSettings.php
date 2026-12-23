<?php

namespace App\Modules\CityBus\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M40.03 What a business sets about its buses, kept as businesses.settings
 * "city_bus" over the starting values here, and the fixed limits
 * (config hisabdali.city_bus). Added by hand (batch 26).
 */
final class BusSettings
{
    /** Tickets by vehicle; what a conductor owes, by party; what was let off, by vehicle. */
    public const INCOME = '4953';

    public const DUE = '1100';

    public const LET_OFF = '4960';

    /** What the other owners are owed, by party, and that as a cost of the business. */
    public const OWED = '2150';

    public const SHARED = '5985';

    /** Costs out of the day's cash, in the order of the form => which cost of the road (TripSettings::heads) names the heading. */
    public const COSTS = ['fuel' => 'fuel', 'toll' => 'toll', 'terminal' => 'toll', 'food' => 'food', 'wash' => 'other', 'driver_pay' => 'driver_pay', 'conductor_pay' => 'helper_pay', 'helper_pay' => 'helper_pay', 'other' => 'other'];

    /** Those that may be a percent of the tickets. */
    public const WAGES = ['driver_pay', 'conductor_pay', 'helper_pay'];

    public const REASONS = ['repair', 'no_crew', 'sick', 'strike', 'no_fuel', 'police', 'holiday', 'other'];

    public const SHIFTS = ['full', 'day', 'night'];

    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // A sheet can be written for a day so many days ago.
        'back_days' => 30,
        // One notice a day, in the app only, when a running bus has no sheet for yesterday, from this hour on.
        'notice' => 1,
        'notice_hour' => 10,
    ];

    private const FIXED = [
        'back_days_max' => 90,
        'fares_max' => 8,
        'rounds_max' => 40,
        // Numbers of one stretch of a ticket book.
        'book_max' => 5000,
        'reason_min' => 3,
        // A bus with a sheet in so many days is running.
        'running_days' => 14,
        'owners_max' => 10,
        // The longest time shared at once.
        'share_days_max' => 370,
        'per_page' => 20,
        'statement_years' => 5,
    ];

    /** @return array{back_days: int, notice: int, notice_hour: int} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['city_bus'] ?? []);

        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.city_bus'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.city_bus.'.$key) ?? self::FIXED[$key] ?? null;
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** The books are closed up to and with this day. */
    public static function lockDate(Business $business): ?string
    {
        $raw = $business->getAttribute('lock_date');

        return $raw ? CarbonImmutable::parse($raw)->toDateString() : null;
    }

    public static function firstDay(Business $business): string
    {
        $back = CarbonImmutable::parse(self::today())->subDays(self::of($business)['back_days'])->toDateString();
        $lock = self::lockDate($business);

        return $lock === null ? $back : max($back, CarbonImmutable::parse($lock)->addDay()->toDateString());
    }

    /** @throws BusException future, locked, too_old */
    public static function mustBeOpen(Business $business, string $day): void
    {
        $lock = self::lockDate($business);

        match (true) {
            $day > self::today() => throw new BusException('future', [], 'day'),
            $lock !== null && $day <= $lock => throw new BusException('locked', ['date' => Display::date(CarbonImmutable::parse($lock))], 'day'),
            $day < self::firstDay($business) => throw new BusException('too_old', ['days' => Display::number(self::of($business)['back_days'])], 'day'),
            default => null,
        };
    }

    /** @param array<string, int> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $row->forceFill(['settings' => ['city_bus' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);

            if (($changes = Audit::compare($old, $new)) !== []) {
                Audit::record('transport.city_bus.settings', $row, summary: __('city_bus.audit.settings', [], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
