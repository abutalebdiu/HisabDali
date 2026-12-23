<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M79.10 The business's own rules (/panel/staff_funds/settings) for tax on
 * salary, the provident fund and gratuity, kept as businesses.settings
 * "staff_funds" over the starting values, and the fixed figures of the law
 * that are config('hisabdali.staff_funds') only. Each part is off until the
 * business switches it on and writes who confirmed the rules. The figures of
 * the Labour Act are what we read on 23 December 2026 (see LAW); no lawyer
 * has confirmed them. Added by hand (batch 26).
 */
final class FundSettings
{
    public const PARTS = ['tax', 'pf', 'gratuity'];

    /** Where the starting values come from; shown on the settings page. */
    public const LAW = [
        'read_on' => '2026-12-23',
        'state' => 'to_confirm',
        // bdlaws.minlaw.gov.bd, Act 42 of 2006 and the amendment Act 43 of 2026.
        'pf' => 'Labour Act 2006, s. 264',
        'gratuity' => 'Labour Act 2006, s. 2(10), s. 14(3)',
        'tax' => 'Income Tax Act 2023, s. 86',
    ];

    /** Starting values of what the business changes. */
    public const EDITABLE = [
        'tax_on' => 0, 'tax_by' => null, 'tax_day' => null,
        'pf_on' => 0, 'pf_by' => null, 'pf_day' => null,
        // Of the monthly basic pay, hundredths of a percent.
        'pf_own_bp' => 700,
        'pf_business_bp' => 700,
        // Takes part from so many full months of service on.
        'pf_min_months' => 12,
        // [years of service, percent of the business's part that is the employee's when they leave], rising.
        'pf_vesting' => [[0, 100]],
        'gratuity_on' => 0, 'gratuity_by' => null, 'gratuity_day' => null,
        // Days of pay for each year; the longer ones when service is over so many years.
        'gratuity_days' => 30,
        'gratuity_long_days' => 45,
        'gratuity_long_after' => 10,
        // More than six months of a year count as a year.
        'gratuity_round' => 1,
        // Given from so many counted years of service on.
        'gratuity_from_years' => 1,
        // Keys of allowances that count like the basic pay (dearness, ad hoc).
        'gratuity_allowances' => [],
    ];

    /** Config only. */
    private const FIXED = [
        // Books: wages, tax to deposit, provident fund, gratuity set aside, the business's part, gratuity as a cost, opening.
        'accounts' => ['wages' => '5140', 'tax' => '2170', 'pf' => '2175', 'gratuity' => '2180', 'pf_cost' => '5986', 'gratuity_cost' => '5987', 'opening' => '3030'],
        // s. 264: what the law names; other values only warn.
        'pf_law_bp' => [700, 800],
        // s. 2(10): at least so many days.
        'gratuity_law' => ['days' => 30, 'long_days' => 45, 'long_after' => 10],
        // Last day to deposit kept tax: so many days after the month; June: kept by the 20th within 7 days, later the next day.
        'deposit_days' => 14, 'june_until' => 20, 'june_days' => 7, 'june_late_days' => 1,
        // Days before the last day on which the notice comes, and its hour.
        'news_days' => 3, 'news_time' => '10:10',
        // Month and day of the four returns of a year; only shown.
        'returns' => ['10-25', '01-25', '04-25', '07-25'],
        // Employees of a sheet with kept money in one entry of the books (four lines each), and lines of a voucher.
        'entry_people' => 100, 'voucher_people' => 300,
        'dependants_max' => 10,
        'reason' => [3, 200],
        'undo_reason' => [10, 200],
        'per_page' => 24,
        // Years a certificate can be made for, back from now.
        'years_back' => 6,
    ];

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['staff_funds'] ?? []);

        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.staff_funds'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE));
    }

    /** Is a part (tax, pf, gratuity) on for this business? */
    public static function isOn(Business $business, string $part): bool
    {
        return (int) self::of($business)[$part.'_on'] === 1;
    }

    /** A fixed figure. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.staff_funds.'.$key, data_get(self::FIXED, $key));
    }

    /** One part of the settings. @param array<string, mixed> $values */
    public static function save(Business $business, string $part, array $values): void
    {
        $mine = array_filter(self::EDITABLE, fn (string $key) => str_starts_with($key, $part.'_'), ARRAY_FILTER_USE_KEY);

        DB::transaction(function () use ($business, $part, $values, $mine) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, $mine));
            $row->forceFill(['settings' => ['staff_funds' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare(array_intersect_key($old, $mine), array_intersect_key($new, $mine));

            if ($changes !== []) {
                Audit::record('hr.fund.settings', $row, summary: __('staff_funds.audit.settings', ['part' => __('staff_funds.parts.'.$part, [], 'bn'), 'count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }

    /** Percent of the business's part that belongs to somebody with so many full years. @param array<string, mixed> $settings */
    public static function vested(array $settings, int $years): int
    {
        $percent = 0;

        foreach ((array) $settings['pf_vesting'] as [$from, $to]) {
            $years >= (int) $from && $percent = (int) $to;
        }

        return $percent;
    }
}
