<?php

namespace App\Modules\InputUse\Support;

/**
 * M06.03 input-use settings from config('hisabdali.input_use.*'), with the
 * defaults below used until that block is added to config/hisabdali.php
 * (batch 8 report, CONFIG). Code reads these settings only through here.
 */
final class InputUseSettings
{
    public const DEFAULTS = [
        // FR-M06.03-01 [PROPOSED, OI-92]: the activity types that take inputs from stock.
        'activity_types' => ['seedbed', 'sowing', 'transplanting', 'irrigation', 'fertilizer', 'pesticide'],
        // FR-M06.03-05: own crop (a produce item) only as seed, on these types.
        'crop_as_seed_types' => ['seedbed', 'sowing', 'transplanting'],
        // FR-M06.03-11: input lines on one activity.
        'max_lines' => 20,
        // Empty rows the web form offers below the saved lines.
        'blank_rows' => 3,
        // BR-M06.03-03 [PROPOSED]: platform category keys offered first, by activity type.
        'suggested_categories' => [
            'seedbed' => ['seed'], 'sowing' => ['seed'], 'transplanting' => ['seed'],
            'fertilizer' => ['fertilizer'], 'pesticide' => ['pesticide'], 'irrigation' => ['fuel'],
        ],
        // FR-M06.03-04 (BR-M13.07-04): debit heading by the item's top-level platform category key.
        // The platform list has no fuel or packaging category yet; spare_parts stands for "spare".
        'category_accounts' => [
            'seed' => '5100', 'fertilizer' => '5110', 'pesticide' => '5120', 'fuel' => '5180',
            'spare_parts' => '5190', 'packaging' => '5290', 'other' => '5290',
        ],
        // A produce item used as seed (own crop), and an item without a known category.
        'crop_seed_account' => '5100',
        'default_account' => '5290',
        // List page.
        'per_page' => 25,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.input_use.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return list<string> */
    public static function list(string $key): array
    {
        return array_values(array_map('strval', (array) self::get($key)));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $v = array_values((array) self::get($key));

        return [(int) ($v[0] ?? 0), (int) ($v[1] ?? 0)];
    }

    public static function takesInputs(string $activityType): bool
    {
        return in_array($activityType, self::list('activity_types'), true);
    }

    public static function takesCrop(string $activityType): bool
    {
        return in_array($activityType, self::list('crop_as_seed_types'), true);
    }
}
