<?php

namespace App\Modules\BakerWages\Support;

/** M67.05 Limits of the pages of wages: config hisabdali.baker_wages over these. No wage is proposed by the software. Added by hand (batch 40). */
final class WageSettings
{
    private const DEFAULTS = [
        'per_page' => 30,
        // Makers and batches of one reckoning at most.
        'people_max' => 60,
        'batches_max' => 2000,
        // The most for one rate, and for one sum by hand or one payment, in taka.
        'max_rate' => 100000,
        'max_sum' => 1000000,
        'batches_on_page' => 100,
        // Several who made one batch, and the largest share of one.
        'makers_max' => 10,
        'share_max' => 100,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.baker_wages.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
