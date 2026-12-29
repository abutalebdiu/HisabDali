<?php

namespace App\Modules\FactoryGoods\Support;

use App\Support\Access\Access;
use Carbon\CarbonImmutable;

/** M70 Numbers of the pages of a factory (config hisabdali.factory); no material, no rate of waste and no price is among them. Added by hand (batch 41). */
final class FactorySettings
{
    private const FIXED = [
        // Rows of a list of materials the form starts with, and at most.
        'bom_rows' => 8,
        'bom_max' => 40,
        // Empty rows offered where what was used is typed.
        'free_rows' => 4,
        // Against a slip of the finger: most of one good in an order or a list, highest percent lost on the way, days ahead an order is planned.
        'qty_max' => 1000000,
        'loss_max' => 100,
        'ahead_days' => 730,
        // Hours (Dhaka) between which the notice of late orders goes out.
        'news_hours' => [7, 11],
        'per_page' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.factory.'.$key) ?? self::FIXED[$key];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** What goods cost is for who may see purchases, as on the pages of items. */
    public static function seesCost(): bool
    {
        return Access::allows('core.purchase.purchase.view');
    }

    /** What a product is made of is a secret of the factory. */
    public static function seesBom(): bool
    {
        return Access::allows('commerce.factory.bom.view');
    }
}
