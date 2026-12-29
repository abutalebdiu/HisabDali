<?php

namespace App\Modules\FurnitureGoods\Support;

use App\Support\Access\Access;
use Carbon\CarbonImmutable;

/** M71 Numbers of the pages of a furniture workshop (config hisabdali.furniture); no price, no loss of sawing and no size is among them. Added by hand (batch 42). */
final class FurnitureSettings
{
    private const FIXED = [
        // Rows a paper of measured wood starts with, and at most.
        'tally_rows' => 6,
        'tally_max' => 100,
        // Rows of goods a form of sawing or making starts with, and at most.
        'make_rows' => 5,
        'make_max' => 40,
        // Against a slip of the finger: longest piece in feet, widest or thickest side or girth in inches, pieces of one row, most of one good.
        'length_max' => 100,
        'inch_max' => 500,
        'pieces_max' => 5000,
        'qty_max' => 100000,
        // The showroom looks back so many days for what was sold.
        'sold_days' => 30,
        'per_page' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.furniture.'.$key) ?? self::FIXED[$key];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** What wood, goods and an order cost. */
    public static function seesCost(): bool
    {
        return Access::allows('commerce.furniture.cost.view');
    }

    /** The worth of the stock: as on the pages of items, for who may see purchases, or the costs of orders. */
    public static function seesWorth(): bool
    {
        return Access::allowsAny(['core.purchase.purchase.view', 'commerce.furniture.cost.view']);
    }
}
