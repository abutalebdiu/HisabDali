<?php

namespace App\Modules\FishProfit\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M85.06 Values of the profit by cycle; config('hisabdali.fish_profit.…') wins over these. Added by hand (batch 48). */
final class FishProfitSettings
{
    private const DEFAULTS = [
        // Cycles beside each other at once; the older ones on "সব দেখুন".
        'shown' => 24,
        // What counts in the cost of a cycle until he ticks otherwise (to be confirmed by the owner).
        'counted' => ['lease' => true, 'linked' => true, 'before' => true, 'own' => false],
        // Lines of papers named one by one on the page of a cycle.
        'papers_max' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.fish_profit.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
