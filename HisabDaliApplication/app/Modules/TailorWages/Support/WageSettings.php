<?php

namespace App\Modules\TailorWages\Support;

/** M62.04 Limits of the pages of wages: config hisabdali.tailor_wages over these. No wage is proposed by the software. Added by hand (batch 38). */
final class WageSettings
{
    private const DEFAULTS = [
        'per_page' => 30,
        // Tailors and pieces of one reckoning at most.
        'people_max' => 60,
        'pieces_max' => 2000,
        // The most for one piece, and for one sum by hand or one payment, in taka.
        'max_rate' => 100000,
        'max_sum' => 1000000,
        'pieces_on_page' => 100,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.tailor_wages.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
