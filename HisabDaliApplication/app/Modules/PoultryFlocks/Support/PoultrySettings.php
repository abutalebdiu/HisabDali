<?php

namespace App\Modules\PoultryFlocks\Support;

use App\Modules\Livestock\Support\LivestockSettings;

/** M57 Values of a poultry farm; config('hisabdali.poultry.…') wins over these. Added by hand (batch 35). */
final class PoultrySettings
{
    private const DEFAULTS = [
        // What birds are kept for, and which of them may lay eggs.
        'uses' => ['broiler', 'layer', 'sonali', 'duck', 'breeder', 'other'],
        'layers' => ['layer', 'breeder', 'duck', 'sonali', 'other'],
        // Kinds of a group of M30 that are birds.
        'kinds' => ['chicken', 'duck', 'pigeon', 'other'],
        // Names to tap on the form: only names, no advice.
        'breeds' => ['Cobb 500', 'Ross 308', 'Hubbard', 'Hy-Line', 'Hisex', 'সোনালি', 'খাকি ক্যাম্পবেল'],
        'finished_shown' => 20,
        'target_max' => 2000,
        // Evening sheet: how many days back may be written, kg in a bag until he says it, hints against his own day before.
        'back_days' => 7,
        'bag_kg' => 50,
        'drop_pct' => 25,
        'sheet_max' => 40,
        'table_days' => 60,
        // A word in the app when a running flock has no line that day.
        'notice_on' => true,
        'notice_time' => '20:00',
        // Lines on the empty sheet for the shed.
        'blank_days' => 31,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.poultry.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }
}
