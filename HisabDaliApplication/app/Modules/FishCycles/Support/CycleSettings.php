<?php

namespace App\Modules\FishCycles\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M85.02 Values of the cycles of a fish farm; config('hisabdali.fish_cycles.…') wins over these. Added by hand (batch 47). */
final class CycleSettings
{
    private const DEFAULTS = [
        // Species rows on the form: shown at once, and at most.
        'rows' => 3,
        'rows_max' => 10,
        'finished_shown' => 20,
        'per_kg_max' => 1000000,
        'kg_max' => 100000,
        'target_max' => 100000,
        // Days of a cycle's page by day, newest first.
        'days_shown' => 30,
        'before_max_days' => 730,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.fish_cycles.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
