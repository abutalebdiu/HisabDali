<?php

namespace App\Modules\Machinery\Support;

/**
 * Settings of M07.04 machinery hire and costs, read from
 * config('hisabdali.machinery.*') with these defaults (SRS R1 Part 3b
 * M07.04, BR-M07.04-03 [PROPOSED-G4, OI-86], FR-M07.04-16).
 */
class MachinerySettings
{
    public const DEFAULTS = [
        // Module code that switches the machinery screens on (M31.03).
        'module' => 'M07',
        // Hire in: the debit account by kind of work (BR-M07.04-03); a kind not listed uses "others".
        'hire_in_accounts' => [
            'tilling' => '5160',
            'irrigation' => '5130',
            'carrying' => '5200',
            'others' => '5150',
        ],
        'hire_out_account' => '4030',
        'payable' => '2010',
        'receivable' => '1100',
        'default_payment' => '1010',
        // Own machine running costs (BR-M07.04-08; M13.03 in MS3).
        'cost_accounts' => [
            'fuel' => '5180',
            'repair' => '5190',
            'other' => '5290',
        ],
        'work_kinds' => ['tilling', 'irrigation', 'threshing', 'harvesting', 'spraying', 'carrying', 'other'],
        // machine_kind of asset/machine → the work kind the form starts with.
        'work_kind_from_machine' => [
            'power_tiller' => 'tilling', 'tractor' => 'tilling', 'pump' => 'irrigation',
            'thresher' => 'threshing', 'harvester' => 'harvesting', 'sprayer' => 'spraying', 'other' => 'other',
        ],
        // Charge bases; "day" is a build addition to the SRS's hour, area and fixed.
        'charge_bases' => ['hour', 'area', 'day', 'fixed'],
        // machine_use.max_hours_per_entry (FR-M07.04-16).
        'max_hours_per_entry' => 24,
        'max_days_per_entry' => 366,
        // Ownerships of a machine that is not one's own (SRS "rented_in").
        'rented_ownerships' => ['lease', 'hired'],
        'closed_operation_statuses' => ['completed', 'abandoned', 'cancelled', 'closed'],
        // Largest rate with 4 decimals (BR-NUM-03, rate 14,4) and largest money amount in taka.
        'max_rate' => 9999999999.9999,
        'max_amount' => 999999999999.99,
        'recent_rows' => 20,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.machinery.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** Account code a hire in of this kind of work is charged to. */
    public static function hireInAccount(string $workKind): string
    {
        $map = (array) self::get('hire_in_accounts');

        return (string) ($map[$workKind] ?? $map['others'] ?? '5150');
    }

    public static function costAccount(string $costKind): string
    {
        $map = (array) self::get('cost_accounts');

        return (string) ($map[$costKind] ?? $map['other'] ?? '5290');
    }
}
