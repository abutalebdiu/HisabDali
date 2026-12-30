<?php

namespace App\Modules\Labour\Support;

/**
 * Limits and account codes of M07.01 and M07.02, read from
 * config/hisabdali.php "labour" (block given in the batch 3 report). The
 * defaults below are used until the lead adds that block, so the pages
 * work either way; once it is there the config wins key by key.
 *
 *     LabourSettings::get('max_headcount');        // 50
 *     LabourSettings::account('wages_payable');    // '2020'
 */
class LabourSettings
{
    /** SRS R1 Part 3b M07.01, M07.02 and the platform_settings keys "labor.*" [PROPOSED]. */
    public const DEFAULTS = [
        // Module code that switches the labour screens on (M31.03). M79 (HR) also gives the worker role.
        'module' => 'M07',
        // Farm chart codes (Part 1 §5.6, [PROPOSED-G4]).
        'accounts' => [
            'wages' => '5140',          // Dr on a wage bill
            'wages_payable' => '2020',  // Cr on a wage bill, Dr on a payment (party required)
            'advance' => '1110',        // M07.03: money given before the work (party required)
            'default_payment' => '1010',
        ],
        // Day portions of pay basis "day" (FR-M07.02 field day_portion).
        'portions' => ['full' => 1, 'half' => 0.5],
        // labor.max_daily_rate, in taka.
        'max_daily_rate' => 99999.99,
        // labor.max_headcount.
        'max_headcount' => 50,
        // A contract row's amount, in taka (M07.02 field amount: 0.01–9,999,999.99).
        'max_contract_amount' => 9999999.99,
        // labor.sheet_max_rows (FR-M07.02-16).
        'sheet_max_rows' => 300,
        // Crop cycle statuses that refuse new attendance online (FR-M07.02-10, FR-M41.01-06).
        'closed_operation_statuses' => ['completed', 'abandoned', 'cancelled', 'closed'],
        // Length of a cancel or reversal reason (M07.02 field reason).
        'reason' => [10, 250],
        // First day of the week grid: Saturday (FR-M07.02-12). Carbon day number (6 = Saturday).
        'week_starts_on' => 6,
        // Skills offered on the worker form (build addition, not in the SRS).
        'skills' => ['general', 'tilling', 'planting', 'weeding', 'harvesting', 'spraying', 'irrigation', 'sardar'],
        // Attendance rows shown per worker on the worker page.
        'recent_rows' => 31,
        // M07.03 (batch 50): an advance above so many days of the daily wage is asked about again; days after which a
        // wage still owed and an advance still out are marked on the list.
        'advance_warn_days' => 30,
        'dues_old_days' => 14,
        'advance_old_days' => 60,
        // NTF-20 (batch 51): when the reminder of the pay day goes, Dhaka time.
        'pay_day_time' => '07:00',
    ];

    public static function get(string $key): mixed
    {
        $value = config('hisabdali.labour.'.$key);

        return $value ?? data_get(self::DEFAULTS, $key);
    }

    /** Account code of a role in the wage postings. */
    public static function account(string $role): string
    {
        return (string) self::get('accounts.'.$role);
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = (array) self::get($key);

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }
}
