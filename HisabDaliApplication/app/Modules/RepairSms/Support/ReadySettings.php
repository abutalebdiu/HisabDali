<?php

namespace App\Modules\RepairSms\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M63.03 The SMS switch of a repair table with its limits and words, kept
 * as businesses.settings "repair_sms" over the starting values of
 * config('hisabdali.repairs.sms'), and the limits that are config only. SMS
 * cost the business money, so they start off. Added by hand (batch 38).
 */
final class ReadySettings
{
    public const EDITABLE = ['sms' => 0, 'sms_day' => 50, 'sms_month' => 1000, 'ready_bn' => null, 'ready_en' => null];

    private const NUMBERS = ['sms', 'sms_day', 'sms_month'];

    /** Config only. */
    private const FIXED = [
        'sms_day_max' => 500,
        'sms_month_max' => 10000,
        // Parts of one SMS at most, with the longest name.
        'sms_segments' => 3,
        // Hours in which an SMS may go: from 9 AM to 9 PM.
        'sms_from' => 9,
        'sms_until' => 21,
        // SMS for one business in one run of the job.
        'sms_batch' => 20,
        'sms_stuck_minutes' => 15,
        // Nobody is told any more about a thing that has been ready for so many days.
        'late_days' => 120,
        'list_max' => 100,
        'keep_months' => 12,
        // Names in an SMS are cut to so many letters.
        'letters' => ['name' => 20, 'business' => 30, 'thing' => 30],
    ];

    /** @return array{sms: int, sms_day: int, sms_month: int, ready_bn: ?string, ready_en: ?string} */
    public static function of(Business $business): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.repairs.sms'), self::EDITABLE), array_intersect_key(self::saved($business), self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return data_get((array) config('hisabdali.repairs.sms'), $key) ?? data_get(self::FIXED, $key);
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
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));

            foreach ($new as $key => $value) {
                $new[$key] = in_array($key, self::NUMBERS, true) ? (int) $value : (filled($value) ? trim((string) $value) : null);
            }

            self::write($row, $new);
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('commerce.phone_shop.sms.settings', $row, summary: __('repair_sms.audit.settings', ['count' => (string) count($changes)], 'bn'), changes: $changes, business: $row);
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
        return (array) (($business->settings ?? [])['repair_sms'] ?? []);
    }

    /** @param array<string, mixed> $values */
    private static function write(Business $row, array $values): void
    {
        $settings = (array) ($row->settings ?? []);
        $row->forceFill(['settings' => ['repair_sms' => $values + (array) ($settings['repair_sms'] ?? [])] + $settings])->save();
    }
}
