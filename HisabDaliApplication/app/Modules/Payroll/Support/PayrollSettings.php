<?php

namespace App\Modules\Payroll\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M79.04, M79.05, M79.08 The business's own rules for pay
 * (/panel/payroll_settings), kept as businesses.settings "payroll" over the
 * starting values of config('hisabdali.payroll'), and the fixed limits that
 * are config only. The starting values follow what we read of the Bangladesh
 * Labour Act 2006 and Rules 2015; no lawyer has looked at them, and every
 * business sets its own. Added by hand (batch 19).
 */
final class PayrollSettings
{
    public const ABSENCE_BY = ['calendar', 'thirty', 'working', 'none'];

    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // A day away costs the month's pay divided by: the days of the month, 30, the working days; none = nothing.
        'absence_by' => 'calendar',
        // Of the whole pay (gross) or of the basic alone.
        'cut_from' => 'gross',
        // Half a day's pay for a day marked half.
        'cut_half' => 1,
        // So many late days cost one day; 0 = never.
        'late_days' => 0,
        // A working day nobody marked: paid (with a warning) or absent.
        'not_marked' => 'paid',
        // Hours in a day and in a month, for the hour of overtime and of leave.
        'day_hours' => 8,
        'month_hours' => 208,
        // Overtime on a new pay form, hundredths: 200 = twice.
        'over_times' => 200,
        // Fines of a month at most this percent of the pay; 0 = no limit.
        'fine_max_percent' => 10,
        // Warn under this pay of a month, taka; 0 = no warning.
        'minimum_taka' => 0,
        // Bonus: least months of service, and a festival bonus over this percent of the basic is warned about (0 = never).
        'bonus_min_months' => 12,
        'festival_max_percent' => 100,
        // Who checked a run does not approve it while somebody else could.
        'two_people' => 1,
        // Working days after the month in which it should be paid.
        'pay_within_days' => 7,
    ];

    /** Least and most of the numbers. */
    public const RANGES = [
        'cut_half' => [0, 1], 'late_days' => [0, 15], 'day_hours' => [1, 16], 'month_hours' => [50, 400], 'over_times' => [0, 500], 'fine_max_percent' => [0, 100],
        'minimum_taka' => [0, 1000000], 'bonus_min_months' => [0, 120], 'festival_max_percent' => [0, 1000], 'two_people' => [0, 1], 'pay_within_days' => [1, 60],
    ];

    /** Config only. */
    private const FIXED = [
        // Books: wages, wages payable, advance to staff.
        'accounts' => ['wages' => '5140', 'payable' => '2020', 'advance' => '1110'],
        // Most for one amount, taka.
        'max_taka' => 10000000,
        'reason' => [3, 200],
        // The ledger wants at least this many letters for a reversal.
        'reverse_reason' => [10, 200],
        'changes_max' => 20,
        // People in one entry of the books (three lines each).
        'entry_people' => 150,
        'per_page' => 24,
        // SMS sent at one press.
        'sms_batch' => 100,
        // Looking at the same salary again within this many minutes is not written down again.
        'viewed_minutes' => 60,
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.payroll'), self::EDITABLE));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['payroll'] ?? []);

        return array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.payroll.'.$key, data_get(self::FIXED, $key));
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $row->forceFill(['settings' => ['payroll' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('hr.payroll.settings', $row, summary: __('payroll.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
