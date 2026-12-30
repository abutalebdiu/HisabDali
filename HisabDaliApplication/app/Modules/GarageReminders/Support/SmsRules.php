<?php

namespace App\Modules\GarageReminders\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M84.05 The two SMS switches of a garage (the vehicle is ready; the next
 * service) with days, limits and words, kept as businesses.settings
 * "garage_sms" over the starting values of config('hisabdali.garage_sms').
 * SMS cost the garage money: both start off, and the limits are empty until
 * the owner types them. Added by hand (batch 47).
 */
final class SmsRules
{
    /** before: days before the next service. */
    public const EDITABLE = ['ready' => 0, 'service' => 0, 'before' => null, 'sms_day' => null, 'sms_month' => null, 'ready_bn' => null, 'ready_en' => null, 'service_bn' => null, 'service_en' => null];

    public const SWITCHES = ['ready', 'service'];

    public const NUMBERS = ['before', 'sms_day', 'sms_month'];

    public const WORDS = ['ready_bn', 'ready_en', 'service_bn', 'service_en'];

    /** Config only. */
    private const FIXED = [
        'before_max' => 30, 'sms_day_max' => 500, 'sms_month_max' => 10000,
        // Parts of one SMS at most, with the longest name.
        'sms_segments' => 3,
        // Hours in which an SMS may go: from 9 AM to 8 PM.
        'sms_from' => 9, 'sms_until' => 20,
        // "Ready" goes so many minutes after the press, so that a press by mistake can be taken back; and not when it has been ready for more days than this.
        'ready_wait_minutes' => 5, 'ready_late_days' => 3,
        // SMS for one garage in one run of the job.
        'sms_batch' => 20, 'sms_stuck_minutes' => 15, 'keep_months' => 12,
        'list_max' => 300,
        // The notice of the day in the app, and when the guesses are worked out anew.
        'notice_time' => '08:05', 'refresh_time' => '01:20',
        // Names in an SMS are cut to so many letters.
        'letters' => ['name' => 20, 'business' => 30, 'vehicle' => 30, 'work' => 30],
    ];

    /** @return array{ready: int, service: int, before: ?int, sms_day: ?int, sms_month: ?int, ready_bn: ?string, ready_en: ?string, service_bn: ?string, service_en: ?string} */
    public static function of(Business $business): array
    {
        $set = array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.garage_sms'), self::EDITABLE), array_intersect_key(self::saved($business), self::EDITABLE));

        foreach ([...self::SWITCHES, ...self::NUMBERS] as $key) {
            $set[$key] = $set[$key] === null ? null : (int) $set[$key];
        }

        return $set;
    }

    public static function get(string $key): mixed
    {
        return data_get((array) config('hisabdali.garage_sms'), $key) ?? data_get(self::FIXED, $key);
    }

    /** One of the two goes by SMS. */
    public static function on(Business $business, ?string $which = null): bool
    {
        $set = self::of($business);

        return $which === null ? $set['ready'] === 1 || $set['service'] === 1 : $set[$which] === 1;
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
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));

            foreach (self::WORDS as $key) {
                $new[$key] = filled($new[$key]) ? trim((string) $new[$key]) : null;
            }

            self::write($row, $new);
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, self::of($row));
            $changes === [] || Audit::record('service.garage.sms.settings', $row, summary: (string) __('garage_sms.audit.settings', [], 'bn'), changes: $changes, business: $row);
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
        return (array) (($business->settings ?? [])['garage_sms'] ?? []);
    }

    /** @param array<string, mixed> $values */
    private static function write(Business $row, array $values): void
    {
        $settings = (array) ($row->settings ?? []);
        $row->forceFill(['settings' => ['garage_sms' => $values + (array) ($settings['garage_sms'] ?? [])] + $settings])->save();
    }
}
