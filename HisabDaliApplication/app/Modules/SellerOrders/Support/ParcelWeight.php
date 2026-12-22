<?php

namespace App\Modules\SellerOrders\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;

/**
 * M19.08 What heavy goods cost on top of the delivery charge. The admin says
 * from which weight and how much for every started kg above it, by how far
 * it goes (ShopRules, heavy_*; off at the start). The weight of one with its
 * packing is the listing's (M15.11); goods sold by weight weigh what is
 * ordered; where neither is known, nothing is added. Added by hand (batch 15).
 */
final class ParcelWeight
{
    /** Thousandths of a kg of one wanted line. @param int $qty thousandths of the selling unit @param int $base thousandths of the base unit */
    public static function ofLine(Business $business, OnlineListing $listing, ?Item $item, int $qty, int $base): int
    {
        if ($listing->weight_kg !== null) {
            return Num::mulDiv(Num::parse((string) $listing->weight_kg, 3), $qty, 1000);
        }

        return self::ofItem($business, $item, $base);
    }

    /** Goods whose base unit is a weight; anything else 0. */
    public static function ofItem(?Business $business, ?Item $item, int $base): int
    {
        if ($business === null || $item?->baseUnit?->dimension !== 'mass') {
            return 0;
        }

        // How many of the base unit one kg is, millionths.
        $factor = $item->baseUnit->key === 'kg' ? 1000000 : (int) (collect(ItemUnits::options($item, $business))->firstWhere('key', 'kg')['factor'] ?? 0);

        return $factor > 0 ? Num::mulDiv($base, 1000000, $factor) : 0;
    }

    /** The extra for a parcel of this weight and tier, paisa. */
    public static function extraPaisa(int $milliKg, string $tier): int
    {
        $over = $milliKg - (int) ShopRules::get('heavy_from_kg') * 1000;

        if (! ShopRules::get('heavy_enabled') || $over <= 0) {
            return 0;
        }

        // The own upazila costs what the own district does.
        return intdiv($over + 999, 1000) * (int) ShopRules::get('heavy_'.($tier === 'upazila' ? 'district' : $tier)) * 100;
    }
}
