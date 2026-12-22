<?php

namespace App\Modules\Receivables\Support;

/**
 * M13.04 Receivables and payables "পাওনা-দেনা" (SRS R1 Part 4b M13.04)
 * settings. Each value is config('hisabdali.receivables.<key>') when set,
 * else the default here.
 */
final class ReceivablesSettings
{
    public const DEFAULTS = [
        // BR-M13.04-01: the groups and their accounts. A group with one_row_per_account
        // shows one row per party and account (loans); the others net their accounts
        // into one row per party (wages: 2020 and 1110, BR-M13.04-07).
        'groups' => [
            'customer' => ['accounts' => ['1100'], 'one_row_per_account' => false],
            'supplier' => ['accounts' => ['2010'], 'one_row_per_account' => false],
            'wages' => ['accounts' => ['2020', '1110'], 'one_row_per_account' => false],
            'loans' => ['accounts' => ['1120', '2100', '2110', '2120'], 'one_row_per_account' => true],
        ],
        // BR-M13.04-03 (dues.ageing_days): ≤ 30, 31–90, ≥ 91.
        'ageing_days' => [30, 90],
        'per_page' => 50,
        'per_page_max' => 100,
        'q_max' => 50,
        'sorts' => ['amount_desc', 'oldest_first', 'name'],
        'default_sort' => 'amount_desc',
        // The voucher type whose items carry the "from the opening balance" tag (MSG-M13.04-09).
        'opening_type' => 'opening_balance',
        // Groups that offer "তাগাদা পাঠান" on a পাবো row (FR-M13.04-08): customers and loans given.
        'reminder_groups' => ['customer', 'loans'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.receivables.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** @return array<string, array{accounts: list<string>, one_row_per_account: bool}> */
    public static function groups(): array
    {
        return (array) self::get('groups');
    }

    /** @return array{0: int, 1: int} */
    public static function ageing(): array
    {
        $days = array_values((array) self::get('ageing_days'));

        return [(int) ($days[0] ?? 30), (int) ($days[1] ?? 90)];
    }
}
