<?php

namespace App\Modules\VetVaccines\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M78.03 The SMS switch of a vet clinic with its days and limits, kept as
 * businesses.settings "vet_sms" over the starting values of
 * config('hisabdali.vet_sms'). SMS cost the clinic money, so they start off.
 * Added by hand (batch 45).
 */
final class SmsRules
{
    /** before: days before the vaccine day. */
    public const EDITABLE = ['sms' => 0, 'before' => 1, 'sms_day' => 50, 'sms_month' => 1000];

    /** Config only. */
    private const FIXED = [
        'before_max' => 7, 'sms_day_max' => 500, 'sms_month_max' => 10000,
        // Hours in which an SMS may go: from 9 AM to 9 PM.
        'sms_from' => 9, 'sms_until' => 21,
        // SMS for one clinic in one run of the job.
        'sms_batch' => 20, 'sms_stuck_minutes' => 15, 'keep_months' => 12,
        // The name of the clinic in an SMS is cut to so many letters.
        'letters' => 30,
        // The notice of the day in the app, days the list looks ahead, rows of the list.
        'notice_time' => '08:00', 'ahead_days' => 30, 'list_max' => 300,
        // How far ahead a next day may lie.
        'next_max_days' => 3700,
    ];

    /** @return array{sms: int, before: int, sms_day: int, sms_month: int} */
    public static function of(Business $business): array
    {
        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.vet_sms'), self::EDITABLE), array_intersect_key(self::saved($business), self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return data_get((array) config('hisabdali.vet_sms'), $key) ?? self::FIXED[$key];
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka');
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
            $new = array_map(intval(...), array_replace($old, array_intersect_key($values, self::EDITABLE)));
            self::write($row, $new);
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);
            $changes === [] || Audit::record('health.vet.sms.settings', $row, summary: (string) __('vet_sms.audit.settings', [], 'bn'), changes: $changes, business: $row);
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

            self::write($row, ['sms_empty' => $empty ? self::now()->toDateString() : null]);
            $business->setRawAttributes($row->getAttributes(), true);

            return true;
        });
    }

    /** @return array<string, mixed> */
    private static function saved(Business $business): array
    {
        return (array) (($business->settings ?? [])['vet_sms'] ?? []);
    }

    /** @param array<string, mixed> $values */
    private static function write(Business $row, array $values): void
    {
        $settings = (array) ($row->settings ?? []);
        $row->forceFill(['settings' => ['vet_sms' => $values + (array) ($settings['vet_sms'] ?? [])] + $settings])->save();
    }
}
