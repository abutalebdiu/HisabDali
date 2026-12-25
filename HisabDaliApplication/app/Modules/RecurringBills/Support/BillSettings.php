<?php

namespace App\Modules\RecurringBills\Support;

use Carbon\Carbon;

/**
 * Settings of M13.13 Recurring expenses and bills, from
 * config('hisabdali.recurring_bills.*'), with the batch-5 defaults below
 * used until that block is added to config/hisabdali.php (see the batch
 * report, CONFIG). Code reads these settings only through here. Added by
 * hand.
 */
final class BillSettings
{
    public const DEFAULTS = [
        // Field limits (SRS §7.4 input fields).
        'name' => [2, 80],
        'interval_days' => [1, 365],
        'day_of_month' => [1, 28],
        'due_after_days' => [0, 60],
        'remind_before_days' => [0, 30],
        'note_max' => 200,
        // Form defaults.
        'default_interval_days' => 30,
        'default_day_of_month' => 1,
        'default_due_after_days' => 7,
        'default_remind_before_days' => 3,
        'payment_account_default' => '1010',
        // Party roles a bill may be paid to (FR party_id: supplier or landlord).
        'party_roles' => ['supplier', 'landlord'],
        // Role a party gets when a payable bill is posted to it (FR-M13.03-04).
        'payable_role' => 'supplier',
        // Payable account of a `payable` bill (BR-M13.13-02).
        'payable_account' => '2010',
        // Expense heading picked first by kind, per chart template (SRS: rent → 5170 or a rent heading; others → 5290).
        'default_accounts' => [
            'farm' => ['rent' => '5170', '*' => '5290'],
            'shop' => ['rent' => '5100', 'electricity' => '5110', 'internet' => '5150', 'mobile' => '5150', '*' => '5290'],
            'service' => ['rent' => '5100', 'electricity' => '5110', 'gas' => '5110', 'internet' => '5150', 'mobile' => '5150', '*' => '5290'],
            // Batch 34 (M56.01): a home; school 5190, an instalment 5210.
            'home' => ['rent' => '5100', 'electricity' => '5110', 'gas' => '5110', 'water' => '5110', 'internet' => '5150', 'mobile' => '5150', 'school' => '5190', 'instalment' => '5210', '*' => '5290'],
            'general' => ['rent' => '5100', 'electricity' => '5110', 'gas' => '5110', 'water' => '5110', 'internet' => '5150', 'mobile' => '5150', '*' => '5290'],
        ],
        // A bill started in the past makes at most this many runs at once (the latest ones); older dates are skipped.
        'catch_up_max' => 3,
        // The daily job (BR-M13.13-01: 06:00 Asia/Dhaka).
        'job_time' => '06:00',
        // Lists.
        'per_page' => 25,
        'runs_on_page' => 24,
        // Due list on the bills page: runs whose reminder day has come, at most this many.
        'due_list_max' => 50,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.recurring_bills.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** Today in Asia/Dhaka, YYYY-MM-DD. */
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    /** Code of the heading a new bill of this kind starts with, for a chart template. */
    public static function defaultAccountCode(string $template, string $kind): string
    {
        $map = (array) (self::get('default_accounts')[$template] ?? self::get('default_accounts')['general'] ?? []);

        return (string) ($map[$kind] ?? $map['*'] ?? '5290');
    }
}
