<?php

namespace App\Modules\Hr\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M79 What a business sets for its own attendance (/panel/hr_settings), kept
 * as businesses.settings "hr" over the starting values of
 * config('hisabdali.hr'), and the fixed limits that are config only.
 * Added by hand (batch 18).
 */
final class HrSettings
{
    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // Days on which nobody has to come, week after week.
        'weekly_off' => ['fri'],
        // A past day can be put right this many days later; today is always open.
        'edit_days' => 7,
        // Later than this many minutes counts as half a day; 0 = never.
        'half_late_minutes' => 120,
        // Less than this percent of the shift worked counts as half a day; 0 = never.
        'half_work_percent' => 60,
        // Staying this many minutes after the shift counts as more hours.
        'over_after' => 30,
        // Employees press "I am here" with their own login, and need the code that is shown at the shop.
        'self_check' => 0,
        'self_code' => 1,
    ];

    /** Least and most of the numbers. */
    public const RANGES = ['edit_days' => [0, 45], 'half_late_minutes' => [0, 480], 'half_work_percent' => [0, 90], 'over_after' => [0, 240], 'self_check' => [0, 1], 'self_code' => [0, 1]];

    public const WEEK = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'E',
        'number_pad' => 4,
        'per_page' => 25,
        'nid_lengths' => [10, 13, 17],
        'photo_kb' => 6144,
        'photo_side' => 900,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        // Letters of a reason (least, most).
        'reason' => [3, 200],
        // The code at the shop: letters, minutes it stands, wrong tries and minutes to wait after them.
        'code_length' => 4,
        'code_minutes' => 5,
        'code_tries' => 5,
        'code_wait' => 15,
        // Hours after the end of the shift in which "I am leaving" can still be pressed; the longest day, also for somebody without a shift.
        'open_hours' => 6,
        'longest_hours' => 20,
        // Employees on one sheet.
        'sheet_max' => 500,
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.hr'), self::EDITABLE));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['hr'] ?? []);

        return array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.hr.'.$key, self::FIXED[$key] ?? null);
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $row->forceFill(['settings' => ['hr' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('hr.settings.updated', $row, summary: __('hr.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
