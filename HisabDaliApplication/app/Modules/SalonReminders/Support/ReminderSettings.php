<?php

namespace App\Modules\SalonReminders\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M42.06 The SMS switch of a salon with its limits, kept as
 * businesses.settings "salon_reminders" over the starting values of
 * config('hisabdali.salon_reminders'), and the limits that are config only.
 * SMS cost the business money, so they start off. Added by hand (batch 26).
 */
final class ReminderSettings
{
    public const EDITABLE = ['sms' => 0, 'sms_day' => 30, 'sms_month' => 500];

    /** Config only. */
    private const FIXED = [
        'sms_day_max' => 300,
        'sms_month_max' => 5000,
        // Parts of one SMS at most, with the longest name and service.
        'sms_segments' => 3,
        // Hours in which an SMS may go: from 9 AM to 9 PM.
        'sms_from' => 9,
        'sms_until' => 21,
        // SMS for one business in one run of the job.
        'sms_batch' => 20,
        'sms_stuck_minutes' => 15,
        // One message a customer in so many days, besides those about a booking.
        'gap_days' => 7,
        // Who booked so few hours ago is not reminded of it.
        'fresh_hours' => 6,
        // Least and most, and where it starts: hours for hours_before, else days.
        'n' => ['day_before' => [1, 1, 1], 'hours_before' => [1, 12, 3], 'after_service' => [3, 365, 30], 'package_ending' => [1, 60, 7], 'card_ending' => [1, 60, 7], 'no_visit' => [14, 365, 60]],
        // Days a reminder waits when nobody looked or the limit was reached.
        'late_days' => ['after_service' => 5, 'no_visit' => 30],
        'after_service_max' => 20,
        // Customers in the list of a day.
        'list_max' => 100,
        // "Came back": so many days after a message.
        'back_days' => 14,
        'keep_months' => 12,
        'job_time' => '03:20',
        // Names in an SMS are cut to so many letters.
        'letters' => ['name' => 20, 'business' => 30, 'service' => 25, 'package' => 25],
    ];

    /** @return array{sms: int, sms_day: int, sms_month: int} */
    public static function of(Business $business): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.salon_reminders'), self::EDITABLE), array_intersect_key(self::saved($business), self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return data_get((array) config('hisabdali.salon_reminders'), $key) ?? data_get(self::FIXED, $key);
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka');
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** An SMS may go now. */
    public static function isOpenHour(): bool
    {
        $hour = self::now()->hour;

        return $hour >= (int) self::get('sms_from') && $hour < (int) self::get('sms_until');
    }

    /** The language of the papers of the business. */
    public static function locale(Business $business): string
    {
        return $business->setting('document_language') === 'en' ? 'en' : 'bn';
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_map(intval(...), array_intersect_key($values, self::EDITABLE)));
            self::write($row, $new);
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('service.salon.reminder.settings', $row, summary: __('salon_reminders.audit.settings', ['count' => (string) count($changes)], 'bn'), changes: $changes, business: $row);
            }
        });
    }

    /** Since when the SMS stand still because none are left, or null. */
    public static function emptySince(Business $business): ?string
    {
        return self::saved($business)['sms_empty'] ?? null;
    }

    /** True when it was changed now: the first to notice tells the owner. */
    public static function setEmpty(Business $business, bool $empty): bool
    {
        return DB::transaction(function () use ($business, $empty) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            if ((self::emptySince($row) !== null) === $empty) {
                return false;
            }

            self::write($row, ['sms_empty' => $empty ? self::today() : null]);
            $business->setRawAttributes($row->getAttributes(), true);

            return true;
        });
    }

    /** @return array<string, mixed> */
    private static function saved(Business $business): array
    {
        return (array) (($business->settings ?? [])['salon_reminders'] ?? []);
    }

    /** @param array<string, mixed> $values */
    private static function write(Business $row, array $values): void
    {
        $settings = (array) ($row->settings ?? []);
        $row->forceFill(['settings' => ['salon_reminders' => $values + (array) ($settings['salon_reminders'] ?? [])] + $settings])->save();
    }
}
