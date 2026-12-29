<?php

namespace App\Modules\EduPay\Support;

/** M74.04 Limits of the pages of a teacher's pay: config hisabdali.edu_pay over these. No pay is proposed by the software. Added by hand (batch 44). */
final class PaySettings
{
    private const DEFAULTS = [
        'per_page' => 30, 'pay_max' => 100, 'rows_on_page' => 24,
        // The most for one class or one student, and the most added or taken off by hand, in taka.
        'max_rate' => 100000, 'max_more' => 1000000,
        // How many months back a month can still be reckoned.
        'months_back' => 24,
    ];

    public static function get(string $key): int
    {
        return (int) config('hisabdali.edu_pay.'.$key, self::DEFAULTS[$key] ?? 0);
    }
}
