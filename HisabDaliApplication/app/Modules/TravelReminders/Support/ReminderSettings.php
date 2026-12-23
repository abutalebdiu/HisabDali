<?php

namespace App\Modules\TravelReminders\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M44.06 What a travel agency sets for its reminders: the days of the notice
 * in the app, the SMS switch with its limits, days and words. Kept as
 * businesses.settings "travel_reminders" over the starting values of
 * config('hisabdali.travel_reminders'); the other limits are config only.
 * SMS cost the business money, so they start off. Added by hand (batch 28).
 */
final class ReminderSettings
{
    public const WORDS = ['departure_bn', 'departure_en', 'papers_bn', 'papers_en', 'due_bn', 'due_en'];

    /** Days are counted before the day in question; 0 = not. */
    public const NUMBERS = [
        // One notice a day in the app, and the days before a departure on which it comes.
        'notice' => 1, 'step_1' => 30, 'step_2' => 7, 'step_3' => 1,
        // Papers that end in so many days are on the page.
        'ending_days' => 60,
        // The agency makes the visa itself: nobody is asked to bring one.
        'visa_ours' => 1,
        'departure_days' => 3, 'papers_days' => 30, 'due_days' => 3,
        'sms' => 0, 'sms_day' => 50, 'sms_month' => 500,
    ];

    /** Config only. */
    private const FIXED = [
        'days_max' => 365,
        'sms_day_max' => 500,
        'sms_month_max' => 10000,
        // Parts of one SMS at most, with the longest names.
        'sms_segments' => 4,
        // Hours in which an SMS may go: from 9 AM to 9 PM.
        'sms_from' => 9,
        'sms_until' => 21,
        // SMS for one business in one run of the job.
        'sms_batch' => 20,
        'sms_stuck_minutes' => 15,
        'list_max' => 100,
        'keep_months' => 12,
        'notice_time' => '08:20',
        // The page looks so many days ahead when nothing is chosen, and these can be chosen.
        'ahead' => [30, 90, 365],
        // Names in an SMS are cut to so many letters.
        'letters' => ['name' => 20, 'business' => 30, 'group' => 25, 'place' => 40],
    ];

    /** @return array<string, int|string|null> the keys of NUMBERS and WORDS */
    public static function of(Business $business): array
    {
        $start = self::NUMBERS + array_fill_keys(self::WORDS, null);

        return array_replace($start, array_intersect_key((array) config('hisabdali.travel_reminders'), $start), array_intersect_key(self::saved($business), $start));
    }

    public static function get(string $key): mixed
    {
        return data_get((array) config('hisabdali.travel_reminders'), $key) ?? data_get(self::FIXED, $key);
    }

    /** Days before a departure on which the notice comes, the most first. @param array<string, mixed> $set @return list<int> */
    public static function steps(array $set): array
    {
        $steps = array_values(array_unique(array_filter([(int) $set['step_1'], (int) $set['step_2'], (int) $set['step_3']], fn (int $d) => $d > 0)));
        rsort($steps);

        return $steps;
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
            $new = array_replace($old, array_intersect_key($values, $old));

            foreach ($new as $key => $value) {
                $new[$key] = array_key_exists($key, self::NUMBERS) ? (int) $value : (filled($value) ? trim((string) $value) : null);
            }

            self::write($row, $new);
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('service.travel.reminder.settings', $row, summary: __('travel_reminders.audit.settings', ['count' => (string) count($changes)], 'bn'), changes: $changes, business: $row);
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
        return (array) (($business->settings ?? [])['travel_reminders'] ?? []);
    }

    /** @param array<string, mixed> $values */
    private static function write(Business $row, array $values): void
    {
        $settings = (array) ($row->settings ?? []);
        $row->forceFill(['settings' => ['travel_reminders' => $values + (array) ($settings['travel_reminders'] ?? [])] + $settings])->save();
    }
}
