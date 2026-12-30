<?php

namespace App\Modules\GarageMechanics\Support;

/** M84.04 Limits against a slip of the finger; config hisabdali.garage_mechanics. No figure of a commission is proposed anywhere. Added by hand (batch 47). */
final class MechanicSettings
{
    private const DEFAULTS = [
        // Taka: most that a fixed commission for one work can be.
        'fixed_max' => 100000,
        // People on one line of labour, and the largest share.
        'hands_max' => 6,
        'share_max' => 100,
        // Rows of a month on the page of one mechanic.
        'rows_max' => 500,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.garage_mechanics.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
