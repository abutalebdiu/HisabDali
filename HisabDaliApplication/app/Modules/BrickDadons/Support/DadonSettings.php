<?php

namespace App\Modules\BrickDadons\Support;

/** M72.03 Limits of the pages of money given ahead: config hisabdali.brick_dadons over these. No sum and no rate is proposed by the software. Added by hand (batch 42). */
final class DadonSettings
{
    private const DEFAULTS = [
        // The most given ahead at once, and for a thousand bricks, in taka (guards against a slip of the finger).
        'max_sum' => 5000000,
        'max_rate' => 100000,
        // Days back that money given can be written.
        'back_days' => 400,
        'people_max' => 2000,
        // Loans one settling can name (lines of its voucher).
        'loans_max' => 90,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.brick_dadons.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
