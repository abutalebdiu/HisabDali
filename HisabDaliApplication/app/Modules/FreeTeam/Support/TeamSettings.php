<?php

namespace App\Modules\FreeTeam\Support;

/** M47.04 Limits of the pages of the team: config hisabdali.free_team over these. No rate and no percent is proposed by the software. Added by hand (batch 29). */
final class TeamSettings
{
    private const DEFAULTS = [
        'per_page' => 30, 'pay_max' => 100, 'rows_on_page' => 30,
        // In taka: one hour, and one sum.
        'max_hour' => 100000, 'max_sum' => 100000000,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.free_team.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
