<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Business;
use App\Modules\Budgets\Support\Months;
use App\Modules\Meters\Models\Meter;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M40.04 What a business sets about its charging garage
 * (/panel/charging/settings), kept as businesses.settings "charging" over the
 * starting values of config('hisabdali.charging'), and the fixed limits.
 * Added by hand (batch 26).
 */
final class ChargingSettings
{
    /** What a customer owes (by party), and the income of charging. */
    public const DUE_ACCOUNT = '1100';

    public const INCOME_ACCOUNT = '4954';

    public const PAPERS = ['thermal80', 'a5', 'a4'];

    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // A night so many days ago can still be written or changed.
        'back_days' => 7,
        // Until this hour of the day the sheet that opens is the one of the evening before.
        'turn_hour' => 12,
        // The electricity meter of the garage (M13.14).
        'meter_id' => null,
        'paper' => 'thermal80',
        // One notice in the app when customers who pay by the month have no bill from this day of the next month on.
        'notice' => 1,
        'notice_day' => 5,
    ];

    /** Config only. */
    private const FIXED = [
        'back_days_max' => 60,
        'rows_max' => 400,
        'per_page' => 30,
        'reason_min' => 3,
        'export_max' => 2000,
        // Most units of one vehicle in one night; more is a slip of the pen.
        'units_max' => 200,
        'months' => 12,
        'job_time' => '10:20',
    ];

    /** @return array{back_days: int, turn_hour: int, meter_id: ?string, paper: string, notice: int, notice_day: int} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['charging'] ?? []);

        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.charging'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.charging.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** The night people write now: in the morning it is the one that began yesterday. */
    public static function night(Business $business): string
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $night = $now->hour < (int) self::of($business)['turn_hour'] ? $now->subDay()->toDateString() : $now->toDateString();

        return self::isOpen($business, $night) ? $night : $now->toDateString();
    }

    public static function firstOpenNight(Business $business): string
    {
        $back = CarbonImmutable::parse(self::today())->subDays((int) self::of($business)['back_days'])->toDateString();
        $lock = self::lockDate($business);

        return $lock === null ? $back : max($back, CarbonImmutable::parse($lock)->addDay()->toDateString());
    }

    /** The books are closed up to and with this day. */
    public static function lockDate(Business $business): ?string
    {
        $raw = $business->getAttribute('lock_date');

        return $raw ? CarbonImmutable::parse($raw)->toDateString() : null;
    }

    public static function isOpen(Business $business, string $night): bool
    {
        return $night <= self::today() && $night >= self::firstOpenNight($business);
    }

    /** @throws ChargingException future, locked, too_old */
    public static function mustBeOpen(Business $business, string $night): void
    {
        $lock = self::lockDate($business);

        match (true) {
            $night > self::today() => throw new ChargingException('future', [], 'night'),
            $lock !== null && $night <= $lock => throw new ChargingException('locked', ['date' => Display::date(CarbonImmutable::parse($lock))], 'night'),
            $night < self::firstOpenNight($business) => throw new ChargingException('too_old', ['days' => Display::number(self::of($business)['back_days'])], 'night'),
            default => null,
        };
    }

    /** The meter of the garage, while it is an electricity meter of this business. */
    public static function meter(Business $business): ?Meter
    {
        $id = self::of($business)['meter_id'];

        return $id === null ? null : Meter::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('utility', 'electricity')->find($id);
    }

    /** The day a bill of a month is written on when nobody says another: its last day, or today. */
    public static function billDay(Business $business, string $month): string
    {
        $day = min(Months::last($month), self::today());
        $lock = self::lockDate($business);

        return $lock !== null && $day <= $lock ? self::today() : $day;
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $settings = (array) ($row->settings ?? []);
            $row->forceFill(['settings' => ['charging' => $new + (array) ($settings['charging'] ?? [])] + $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('transport.charging.settings', $row, summary: __('charging.audit.settings', ['count' => (string) count($changes)], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
