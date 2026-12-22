<?php

namespace App\Modules\Listings\Support;

use App\Models\Business;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\OnlineStock\Support\Allotments;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;

/**
 * M15.04 How much of a listing's row may still be ordered. The stock is the
 * product's own (M09) and the online quantity is M09.05's, so the figure
 * never passes the free stock. Two rows that sell the same product in two
 * units share it. Added by hand (batch 12).
 */
final class ListingStock
{
    /**
     * The most a buyer may order now, thousandths of the row's unit, on its
     * steps and under its own limit; 0 when that is less than the minimum.
     *
     * @param  array<string, array<string, mixed>>|null  $numbers  OnlineStock::numbers of the store, when many rows are asked
     */
    public static function orderable(Business $business, OnlineListing $listing, OnlineListingVariant $variant, ?array $numbers = null): int
    {
        $item = $variant->item;

        // A vehicle or big machine is never ordered (M15.14), whatever rows it may have from before.
        if ($listing->isBig() || ! Allotments::usable($item)) {
            return 0;
        }

        $factor = ItemUnits::factor($item, $business, (string) $variant->unit_id);

        if ($factor === null || $factor <= 0) {
            return 0;
        }

        $storeId = (string) $listing->stock_location_id;
        $free = $numbers === null
            ? OnlineStock::free($business, (string) $item->id, $storeId)
            : (int) ($numbers[OnlineStock::key((string) $item->id, $storeId)]['online'] ?? 0);
        // Rounded down: a buyer never orders goods that are not there.
        $have = intdiv($free * 1000000, $factor);

        if ($variant->max_order !== null) {
            $have = min($have, Num::parse((string) $variant->max_order, Num::QTY));
        }

        $min = Num::parse((string) $variant->min_order, Num::QTY);
        $step = max(1, Num::parse((string) $variant->order_step, Num::QTY));

        return $have < $min ? 0 : $min + intdiv($have - $min, $step) * $step;
    }

    /** Thousandths of the item's base unit in a quantity of the row's unit. */
    public static function toBase(Business $business, OnlineListingVariant $variant, int $qty): int
    {
        $factor = $variant->item === null ? null : ItemUnits::factor($variant->item, $business, (string) $variant->unit_id);

        if ($factor === null) {
            throw new ListingException('unit', ['item' => (string) $variant->item?->name], 'variants');
        }

        return Num::mulDiv($qty, $factor, 1000000);
    }

    /**
     * What the owner gave to online for the products of a listing, for its
     * form: mode, quantity and safety in the row's unit. A product sold in
     * two units shows its quantity on its first row only: saving adds the
     * rows up (Listings::joinSameItem).
     *
     * @return array<string, array{mode: string, qty: string, safety: string}> by variant id
     */
    public static function given(Business $business, OnlineListing $listing): array
    {
        $variants = $listing->variants;
        $numbers = OnlineStock::numbers($business, $variants->pluck('item_id')->map(strval(...))->unique()->values()->all(), (string) $listing->stock_location_id);
        $out = [];
        $seen = [];

        foreach ($variants as $variant) {
            $again = isset($seen[(string) $variant->item_id]);
            $seen[(string) $variant->item_id] = true;
            $n = $numbers[OnlineStock::key((string) $variant->item_id, (string) $listing->stock_location_id)] ?? null;
            $factor = $variant->item === null ? null : ItemUnits::factor($variant->item, $business, (string) $variant->unit_id);
            $inUnit = fn (int $base) => Num::format($factor ? intdiv($base * 1000000, $factor) : 0, 3);
            $out[(string) $variant->id] = [
                'mode' => $n['mode'] ?? OnlineMath::OFF,
                'qty' => $again ? '0.000' : $inUnit((int) ($n['given'] ?? 0)),
                'safety' => $inUnit((int) ($n['safety'] ?? 0)),
            ];
        }

        return $out;
    }
}
