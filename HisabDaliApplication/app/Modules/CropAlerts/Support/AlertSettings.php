<?php

namespace App\Modules\CropAlerts\Support;

use App\Models\Business;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M28.02 What a business sets about its alerts (/panel/weather/alerts/settings),
 * kept as businesses.settings "crop_alerts" over the starting values of
 * config('hisabdali.crop_alerts'), and the limits that are config only.
 * SMS cost the business money, so they start off. Added by hand (batch 25).
 */
final class AlertSettings
{
    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // The look of the evening, from this hour on (Asia/Dhaka).
        'notice' => 1,
        'hour' => 18,
        // Days ahead that are looked at for work the weather is against.
        'ahead' => 3,
        // Work nobody wrote down so many days after its day.
        'late_days' => 3,
        'kinds' => CropAlert::KINDS,
        // One more notice a day when the forecast tells of a storm within a day.
        'sudden' => 1,
        'sms' => 0,
        'sms_kinds' => [CropAlert::DANGER, CropAlert::TASK],
        // For each person.
        'sms_day' => 2,
        'sms_month' => 30,
    ];

    /** Config only; the dangers are in config/hisabdali.php, crop_alerts.dangers. */
    private const FIXED = [
        'hours' => [16, 17, 18, 19, 20],
        'hour_last' => 22,
        'ahead_max' => 3,
        'late_days_max' => 10,
        // Older work than this is not brought up any more.
        'late_back' => 14,
        // A crop begun or planted so many days ago without a list of work.
        'no_list_after' => 7,
        'ready_days' => 7,
        'dry_days' => 4,
        'seedbed_days' => 60,
        // Days before the planned end in which rice may be in flower.
        'flowering' => [20, 40],
        // How far a better day is looked for after the planned one.
        'better_days' => 4,
        // A forecast that could not be renewed for so long is not used.
        'stale_hours' => 24,
        // What cannot wait for the evening.
        'sudden_warnings' => ['storm'],
        'dangers' => [],
        // "Later" comes back for so many days.
        'later_days' => 7,
        'list_days' => 30,
        'agenda_days' => 14,
        'keep_months' => 12,
        'job_time' => '02:50',
        'notice_lines' => 4,
        'people_max' => 5,
        'sms_day_max' => 2,
        'sms_month_max' => 60,
        'sms_segments' => 2,
        // Hours in which an SMS may go.
        'sms_from' => 7,
        'sms_until' => 21,
        'sms_batch' => 60,
        'sms_late_hours' => 14,
        'sms_stuck_minutes' => 15,
    ];

    /** @return array{notice: int, hour: int, ahead: int, late_days: int, kinds: list<string>, sudden: int, sms: int, sms_kinds: list<string>, sms_day: int, sms_month: int} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['crop_alerts'] ?? []);

        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.crop_alerts'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.crop_alerts.'.$key, self::FIXED[$key] ?? null);
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka');
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            self::write($row, $new);
            $business->setRawAttributes($row->getAttributes(), true);
            $plain = fn (array $set) => array_map(fn ($v) => is_array($v) ? implode(', ', $v) : $v, $set);
            $changes = Audit::compare($plain($old), $plain($new));

            if ($changes !== []) {
                Audit::record('agri.weather.alert.settings', $row, summary: __('crop_alerts.audit.settings', ['count' => (string) count($changes)], 'bn'), changes: $changes, business: $row);
            }
        });
    }

    /** Since when the SMS stand still because none are left, or null. */
    public static function emptySince(Business $business): ?string
    {
        return (($business->settings ?? [])['crop_alerts'] ?? [])['sms_empty'] ?? null;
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

    /** @param array<string, mixed> $values */
    private static function write(Business $row, array $values): void
    {
        $settings = (array) ($row->settings ?? []);
        $row->forceFill(['settings' => ['crop_alerts' => $values + (array) ($settings['crop_alerts'] ?? [])] + $settings])->save();
    }
}
