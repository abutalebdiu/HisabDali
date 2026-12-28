<?php

namespace App\Modules\MfsCommissions\Support;

/** M65.03, M65.04 Limits of these pages: config hisabdali.mfs_commissions over these. Guards against a slip of the finger; no rate of a company is proposed. Added by hand (batch 39). */
final class CommissionSettings
{
    private const DEFAULTS = [
        // The highest rate that can be typed, in percent (ten times that in taka for a thousand).
        'percent_max' => 20,
        // The most for one sum that came later, and for one purchase of recharge balance, in taka.
        'sum_max' => 1000000,
        'load_max' => 1000000,
        'per_page' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.mfs_commissions.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
