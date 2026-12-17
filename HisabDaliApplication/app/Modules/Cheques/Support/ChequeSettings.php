<?php

namespace App\Modules\Cheques\Support;

/**
 * Limits and defaults of M13.15 Cheque register and PDC. Each value is
 * read as config('hisabdali.cheques.<key>') first and falls back to
 * DEFAULTS, so the lead can copy DEFAULTS into config/hisabdali.php
 * ("cheques" block). Added by hand (batch 9).
 */
final class ChequeSettings
{
    public const DEFAULTS = [
        'per_page' => 25,
        // Reminder N days before the cheque date (and again on the date) [default to confirm: 3].
        'remind_days_before' => 3,
        // "Due this week" on the PDC list = today and the next N-1 days [default to confirm: 7].
        'week_days' => 7,
        // Which money accounts a cheque can go into / be drawn on [default to confirm: bank only].
        'account_subtypes' => ['bank'],
        // A cheque cannot clear before the date written on it [default to confirm: true].
        'no_clear_before_cheque_date' => true,
        // A cheque is valid this many months from its date (Bangladesh banks: 6) [default to confirm].
        'valid_months' => 6,
        // Reason length for bounce and cancel.
        'reason' => [5, 250],
        // The same cheque number twice from one bank (not cancelled) is refused.
        'unique_number_per_bank' => true,
        // Optional bank charge on a bounce, posted as an expense from our bank
        // account [default to confirm: off]. Account by code: 5220 ব্যাংক ও মোবাইল চার্জ.
        'bounce_charge' => [
            'enabled' => false,
            'expense_account' => '5220',
            'fallback_account' => '5290',
        ],
        // Optional photo of the cheque (private disk, shown through a route that checks the right).
        'photo' => [
            'disk' => 'local',
            'max_kb' => 2048,
            'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.cheques.'.$key, data_get(self::DEFAULTS, $key));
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
}
