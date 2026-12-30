<?php

namespace App\Modules\RestMenu\Support;

/** M82.01, M82.03 Numbers of the menu and the recipes of a restaurant (config hisabdali.rest_menu); no price, no portion and no recipe is among them. Added by hand (batch 46). */
final class MenuSettings
{
    private const FIXED = [
        // Units a dish can be counted in.
        'units' => ['plate', 'piece'],
        // Units a raw material can be kept in: small ones are typed in grams and ml.
        'raw_units' => ['kg', 'litre', 'piece'],
        'sizes_max' => 6,
        // Lines of a pasted menu.
        'paste_max' => 300,
        'price_max' => 1000000,
        'recipe_rows' => 8,
        'recipe_max' => 40,
        'qty_max' => 100000,
        // Bills cut out of the stock by one press.
        'cut_max' => 100,
        // Days back in which food sold without a recipe is counted.
        'without_days' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.rest_menu.'.$key) ?? self::FIXED[$key];
    }
}
