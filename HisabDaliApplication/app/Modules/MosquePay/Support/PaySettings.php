<?php

namespace App\Modules\MosquePay\Support;

/** M48.03 Limits of the pages of pay: config hisabdali.mosque_pay over these. No pay is proposed by the software. Added by hand (batch 30). */
final class PaySettings
{
    private const DEFAULTS = [
        'per_page' => 30, 'pay_max' => 100, 'rows_on_page' => 36,
        // The most of a month, in taka.
        'max_month' => 1000000,
        // How many months back a month can still be written.
        'months_back' => 24,
        // The hint on the grades of the policy of 2025, without sums.
        'grades_hint' => true,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.mosque_pay.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
