<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M38 What a business sets about the daily deposit
 * (/panel/daily_deposits/settings), kept as businesses.settings
 * "daily_deposits" over the starting values of config('hisabdali.daily_deposits'),
 * and the fixed limits that are config only. Added by hand (batch 21).
 */
final class DailySettings
{
    /** What a driver owes (by party), and the income of his vehicle (by asset). */
    public const DUE_ACCOUNT = '1100';

    public const INCOME_ACCOUNT = '4950';

    public const PAPERS = ['thermal80', 'a5', 'a4'];

    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // A day so many days ago can still be written or changed.
        'back_days' => 7,
        // An SMS to the driver for every deposit, from the SMS the business bought.
        'sms' => 0,
        'paper' => 'thermal80',
    ];

    /** Config only. */
    private const FIXED = [
        // When the due of the day is posted.
        'job_time' => '06:00',
        'back_days_max' => 60,
        // How far ahead a target may begin.
        'ahead_days' => 365,
        'note' => 200,
        'rows_max' => 300,
        // Reasons a vehicle stood.
        'stood_reasons' => ['repair', 'sick', 'strike', 'no_fuel', 'police', 'holiday', 'other'],
        // SMS the job sends in one go; after so many hours one is not sent any more; one stopped half way is left after so many minutes.
        'sms_batch' => 60,
        'sms_late_hours' => 20,
        'sms_stuck_minutes' => 15,
    ];

    /** @return array{back_days: int, sms: int, paper: string} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['daily_deposits'] ?? []);

        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.daily_deposits'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.daily_deposits.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** The first day that can still be written: inside the days back, and after the last closed day. */
    public static function firstOpenDay(Business $business): string
    {
        $back = CarbonImmutable::parse(self::today())->subDays((int) self::of($business)['back_days'])->toDateString();
        $lock = self::lockDate($business);

        return $lock === null ? $back : max($back, CarbonImmutable::parse($lock)->addDay()->toDateString());
    }

    /** The books are closed up to and with this day (settings of the ledger, or a closed year). */
    public static function lockDate(Business $business): ?string
    {
        $raw = $business->getAttribute('lock_date');

        return $raw ? CarbonImmutable::parse($raw)->toDateString() : null;
    }

    public static function isOpen(Business $business, string $day): bool
    {
        return $day <= self::today() && $day >= self::firstOpenDay($business);
    }

    /** @throws DailyException future, locked, too_old */
    public static function mustBeOpen(Business $business, string $day): void
    {
        $lock = self::lockDate($business);

        match (true) {
            $day > self::today() => throw new DailyException('future', [], 'day'),
            $lock !== null && $day <= $lock => throw new DailyException('locked', ['date' => Display::date(CarbonImmutable::parse($lock))], 'day'),
            $day < self::firstOpenDay($business) => throw new DailyException('too_old', ['days' => Display::number(self::of($business)['back_days'])], 'day'),
            default => null,
        };
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $settings = (array) ($row->settings ?? []);
            $row->forceFill(['settings' => ['daily_deposits' => $new + (array) ($settings['daily_deposits'] ?? [])] + $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('transport.collection.settings', $row, summary: __('daily_deposits.audit.settings', ['count' => (string) count($changes)], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
