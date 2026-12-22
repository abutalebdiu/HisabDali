<?php

namespace App\Modules\Instalments\Support;

use App\Modules\Vouchers\Support\VoucherException;

/** M13.10 Settings, from config('hisabdali.instalments.*') with these defaults. Added by hand (batch 21). */
final class InstalmentSettings
{
    public const DEFAULTS = [
        // Accounts: the debt (made when first needed, SystemAccounts), interest paid, and where the price stands by itself.
        'debt_account' => '2120',
        'interest_account' => '5210',
        'asset_account' => '1400',
        'land_account' => '1410',
        'payment_account_default' => '1010',
        // The operation every plan is (the ledger dimension), as a loan has one.
        'operation_type' => 'instalment_purchase',
        'schedule_type' => 'instalment_due',
        // Terms.
        'freqs' => ['weekly' => 4, 'monthly' => 12],
        'max_count' => 520,
        'max_years' => 30,
        'default_count' => 12,
        // Equal instalments in whole taka when the sum does not divide; the last one takes what is left over.
        'whole_taka' => true,
        'default_remind_before_days' => 3,
        'remind_before_max' => 30,
        // A thing written with its name in the same step: these types; a plot is added on its own page first.
        'new_asset_types' => ['vehicle', 'machine', 'equipment', 'building', 'other'],
        // The page of all instalments.
        'days_ahead' => 30,
        'due_soon_days' => 7,
        'months' => 6,
        'per_page' => 25,
        'name' => [2, 100],
        'notes_max' => 500,
        'reason' => [10, 250],
        // Days of a new plan: how far back a purchase may be dated is the books' own rule (lock date).
        'opening_enabled' => true,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.instalments.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    public static function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    /** A rule of this module refused: words from lang instalments.errors, shown under a field of the form. @param array<string, mixed> $values */
    public static function refuse(string $key, array $values = [], string $field = 'amount'): VoucherException
    {
        return new VoucherException('instalment_'.$key, (string) __('instalments.errors.'.$key, $values), ['field' => $field]);
    }
}
