<?php

namespace App\Modules\BakeGoods\Support;

use App\Support\Access\Access;
use Carbon\CarbonImmutable;

/** M67.01, M67.02 Numbers of a bakery (config hisabdali.bakery); no shelf life, no recipe and no price is among them. Added by hand (batch 40). */
final class BakeSettings
{
    private const FIXED = [
        // Rows of a recipe the form starts with, and at most.
        'recipe_rows' => 8,
        'recipe_max' => 40,
        // Rows of materials offered for a good without a recipe.
        'free_rows' => 4,
        // Against a slip of the finger: most of one good on a day, in its unit; most days a good keeps.
        'qty_max' => 1000000,
        'shelf_max' => 1000,
        // Days back that the end of a day may still be written (0 = only today).
        'close_days' => 1,
        // Hours (Dhaka) between which the notice of goods past their days goes out.
        'news_hours' => [7, 11],
        'per_page' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.bakery.'.$key) ?? self::FIXED[$key];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** What goods cost is for who may see purchases. */
    public static function seesCost(): bool
    {
        return Access::allows('core.purchase.purchase.view');
    }
}
