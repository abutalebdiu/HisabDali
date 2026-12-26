<?php

namespace App\Modules\PoultryEggs\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M57.04 Values of eggs and sales of a poultry farm; config('hisabdali.poultry_eggs.…') wins over these. Added by hand (batch 35). */
final class EggSettings
{
    private const DEFAULTS = [
        // Pieces in the measures eggs are counted and priced in.
        'units' => ['tray' => 30, 'dozen' => 12, 'hali' => 4, 'hundred' => 100, 'piece' => 1],
        // How many days back the sheet may be written or put right.
        'back_days' => 7,
        // Days of the small line of one flock.
        'line_days' => 14,
        'trays_max' => 100000,
        // Eggs of several days sold at once: how far back they are shared over the flocks at most.
        'shared_days' => 30,
        'list_days' => 31,
        'moves_shown' => 10,
        'per_page' => 25,
        'parties_max' => 500,
        'debtors_shown' => 8,
        // Flocks side by side on the page of profit.
        'compared' => 6,
        'share_days_max' => 366,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.poultry_eggs.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** Eggs in one tray. */
    public static function tray(): int
    {
        return max(1, (int) (self::get('units')['tray'] ?? 30));
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
