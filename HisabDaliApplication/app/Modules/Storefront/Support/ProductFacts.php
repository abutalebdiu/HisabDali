<?php

namespace App\Modules\Storefront\Support;

use App\Models\Business;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingStock;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M16.03 What a buyer sees of the goods themselves on the product page: the
 * day they were harvested, the last day to use them, and whether there are
 * enough. The days are those of the lot (M09.03) that would be sold first
 * from the listing's store, and only when there is one: goods kept without
 * lots, or only in lots that have expired, say nothing. Never the lot's
 * number, supplier, cost or the whole quantity. Added by hand (batch 13).
 */
final class ProductFacts
{
    /**
     * @return array<string, array{lines: list<string>, left: ?string}> by row id: ready lines about the days, and "৫ কেজি" when few are left
     */
    public static function of(OnlineListing $listing): array
    {
        $business = $listing->business;
        $store = $listing->store;
        $items = $listing->variants->pluck('item_id')->map(strval(...))->unique()->values()->all();
        $numbers = OnlineStock::numbers($business, $items, (string) $listing->stock_location_id);
        $lots = [];
        $out = [];

        foreach ($listing->variants as $row) {
            $item = (string) $row->item_id;
            // Two rows can sell the same product in two units.
            $lots[$item] ??= [$store === null ? null : self::nextLot($row, $store, (int) ($numbers[OnlineStock::key($item, (string) $store->id)]['reserved'] ?? 0))];
            $out[(string) $row->id] = ['lines' => self::lines($lots[$item][0]), 'left' => self::left($business, $listing, $row, $numbers)];
        }

        return $out;
    }

    /**
     * The lot the next buyer's goods come from, as StockService picks it:
     * after what is kept for orders already placed. Null when that is goods
     * without a lot, or nothing that has not expired.
     *
     * @param  int  $reserved  thousandths
     */
    private static function nextLot(OnlineListingVariant $row, StockLocation $store, int $reserved): ?Lot
    {
        if ($row->item === null || ! LotTracker::ready() || ! LotTracker::tracks($row->item)) {
            return null;
        }

        $picked = LotTracker::pick($row->item, $store, $reserved + 1, self::today());

        return array_sum(array_column($picked, 'qty')) > $reserved ? end($picked)['lot'] : null;
    }

    /** @return list<string> */
    private static function lines(?Lot $lot): array
    {
        if ($lot === null) {
            return [];
        }

        $day = fn ($date) => ['date' => Display::date($date)];

        return array_values(array_filter([
            $lot->isHarvestLot() ? self::harvested($lot) : null,
            $lot->expires_on !== null ? (string) __('storefront.facts.expires', $day($lot->expires_on)) : null,
        ]));
    }

    private static function harvested(Lot $lot): string
    {
        $days = (int) CarbonImmutable::parse($lot->lot_date->format('Y-m-d'))->diffInDays(CarbonImmutable::parse(self::today()));

        return __(match (true) {
            $days <= 0 => 'storefront.facts.harvested_today',
            $days === 1 => 'storefront.facts.harvested_yesterday',
            default => 'storefront.facts.harvested',
        }, ['date' => Display::date($lot->lot_date), 'days' => Display::number($days)]);
    }

    /** "৫ কেজি" when no more than a few can still be bought. */
    private static function left(Business $business, OnlineListing $listing, OnlineListingVariant $row, array $numbers): ?string
    {
        $few = (int) StorefrontSettings::get('few_left');

        if ($few < 1) {
            return null;
        }

        // The most one buyer may take is a rule, not what is left.
        $open = clone $row;
        $open->max_order = null;
        $left = ListingStock::orderable($business, $listing, $open, $numbers);

        return $left > 0 && $left <= $few * 1000 ? $row->qtyText(Num::format($left, 3)) : null;
    }

    /** Today in Bangladesh (the app clock is UTC). */
    private static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
