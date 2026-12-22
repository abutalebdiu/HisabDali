<?php

namespace App\Support\Site;

use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\ListingStock;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\Num;
use App\Support\Display;

/**
 * M16.01 The buyer's bag, kept in the session as key => quantity until
 * orders come (M17). A sample's key is its slug and its quantity a whole
 * number; a seller's own product is "slug~row" with a quantity in the row's
 * unit, up to 3 decimals. Nothing about price or stock is kept: every look
 * at the bag asks ListingPrices and ListingStock again, so a changed price,
 * a wholesale step or an empty shelf shows at once. Added by hand (batch 12).
 */
final class ShopBag
{
    public const KEY_MAX = 160;

    /** @return array{0: string, 1: ?string} the product's slug and its row */
    public static function split(string $key): array
    {
        return array_pad(explode('~', $key, 2), 2, null);
    }

    public static function key(string $slug, ?string $variantId = null): string
    {
        return $variantId === null ? $slug : $slug.'~'.$variantId;
    }

    /**
     * A row of a real product a buyer may take, or null: the one named, else
     * the only one there is.
     *
     * @return array{0: OnlineListing, 1: OnlineListingVariant}|null
     */
    public static function row(string $slug, ?string $variantId): ?array
    {
        $listing = ShopCatalog::listing($slug);
        $row = $listing === null ? null : ($variantId !== null ? $listing->variants->firstWhere('id', $variantId)
            : ($listing->variants->count() === 1 ? $listing->variants->first() : null));

        return $row === null ? null : [$listing, $row];
    }

    /**
     * Price of a quantity now, and what stops it.
     *
     * @param  int  $qty  thousandths of the row's unit
     * @return array{error: ?string, rate_paisa: ?int, amount_paisa: ?int, base_paisa: ?int, tier: ?array<string, mixed>} error: ready to show
     */
    public static function quote(OnlineListing $listing, OnlineListingVariant $row, int $qty): array
    {
        $quote = ListingPrices::quote($listing->business, $row, $qty);
        $can = ListingStock::orderable($listing->business, $listing, $row);

        $error = match (true) {
            $can <= 0 => __('storefront.bag.stock_out'),
            in_array($quote['error'], ['min', 'step', 'price'], true) => __('storefront.bag.'.$quote['error'], $quote['values']),
            $quote['error'] === 'max' => __('storefront.bag.max', $quote['values']),
            $qty > $can => __('storefront.bag.stock_less', ['qty' => $row->qtyText(Num::format($can, 3))]),
            default => null,
        };

        return ['error' => $error] + $quote;
    }

    /**
     * The whole bag, one sub-order per seller (M19.08). Each one's charge
     * follows the admin's shop rules (M19.09): the tier from the seller to
     * the buyer, once per sub-order or once per product line, free from the
     * free-delivery amount, and none for goods the buyer fetches. Lines that
     * cannot reach the buyer's district, or have an error, are marked and
     * left out of the money; without a district the charge is left open.
     *
     * Money is in paisa in the *_paisa keys; the same in whole taka without
     * the ending is exact for sample products only.
     *
     * @param  array<string, int|string>  $items
     * @return array<string, mixed> with "gone": keys of products that are no longer sold
     */
    public static function make(array $items, ?string $district = null, ?string $upazila = null): array
    {
        $district = Locations::district($district) !== null ? $district : null;
        $lines = [];
        $gone = [];

        foreach ($items as $key => $qty) {
            $line = self::line((string) $key, $qty, $district);
            $line === null ? $gone[] = (string) $key : $lines[] = $line;
        }

        $groups = [];
        foreach ($lines as $line) {
            $groups[$line['product']['seller_key']]['lines'][] = $line;
        }

        $sum = ['subtotal_paisa' => 0, 'delivery' => 0];
        foreach ($groups as &$group) {
            $group = self::group($group['lines'], $district, $upazila);
            $sum['subtotal_paisa'] += $group['subtotal_paisa'];
            $sum['delivery'] += (int) $group['delivery'];
        }
        unset($group);

        $total = $sum['subtotal_paisa'] + $sum['delivery'] * 100;

        return [
            'lines' => $lines, 'groups' => $groups, 'district' => $district, 'gone' => $gone,
            'count' => (int) array_sum(array_map(fn (array $l) => $l['product']['live'] ? 1 : $l['qty'], array_filter($lines, fn (array $l) => $l['ok']))),
            'subtotal_paisa' => $sum['subtotal_paisa'], 'subtotal' => intdiv($sum['subtotal_paisa'], 100),
            'delivery' => $district !== null && $lines !== [] ? $sum['delivery'] : null,
            'blocked' => count(array_filter($lines, fn (array $l) => ! $l['reaches'])),
            'problems' => count(array_filter($lines, fn (array $l) => $l['reaches'] && $l['error'] !== null)),
            // Products of sellers cannot be ordered here before M17; the page says how to buy them.
            'live' => count(array_filter($lines, fn (array $l) => $l['product']['live'])),
            'total_paisa' => $total, 'total' => intdiv($total, 100),
        ];
    }

    /** How many lines the bag has, for the number on its button. */
    public static function count(): int
    {
        return count((array) session('shop.cart', []));
    }

    /** One line, or null when the product is not sold any more. */
    private static function line(string $key, mixed $qty, ?string $district): ?array
    {
        [$slug, $variantId] = self::split($key);

        if ($variantId !== null) {
            $found = self::row($slug, $variantId);
            if ($found === null) {
                return null;
            }
            [$listing, $row] = $found;
            $milli = Num::parse((string) $qty, Num::QTY);
            $quote = self::quote($listing, $row, $milli);
            $product = ShopCatalog::product($listing);
            // The unit and price of this row, not of the cheapest one.
            $product = array_replace($product, [
                'unit' => ['bn' => (string) $row->unit?->name_bn, 'en' => (string) $row->unit?->name_en],
                'price_paisa' => (int) ($quote['rate_paisa'] ?? $quote['base_paisa']),
            ]);
            $reaches = ShopCatalog::canReach($product, $district);

            return [
                'key' => $key, 'product' => $product, 'row' => $product['rows'] > 1 ? $row->title() : null,
                'qty' => Num::format($milli, 3), 'qty_text' => $row->qtyText(Num::format($milli, 3)), 'wholesale' => $quote['tier'] !== null,
                'total_paisa' => (int) $quote['amount_paisa'], 'total' => intdiv((int) $quote['amount_paisa'], 100),
                'reaches' => $reaches, 'error' => $quote['error'], 'ok' => $reaches && $quote['error'] === null,
            ];
        }

        $product = ShopCatalog::listing($slug) === null ? ShopCatalog::find($slug) : null;

        if ($product === null || ! SampleCatalog::inBag($product) || (int) $qty < 1) {
            return null;
        }

        $qty = (int) $qty;
        $reaches = ShopCatalog::canReach($product, $district);

        return [
            'key' => $key, 'product' => $product, 'row' => null, 'qty' => $qty, 'qty_text' => Display::number($qty), 'wholesale' => false,
            'total_paisa' => $product['price_paisa'] * $qty, 'total' => $product['price'] * $qty,
            'reaches' => $reaches, 'error' => null, 'ok' => $reaches,
        ];
    }

    /** One seller's part of the bag. */
    private static function group(array $lines, ?string $district, ?string $upazila): array
    {
        $first = $lines[0]['product'];
        $seller = $first['live'] ? [
            'name' => $first['seller'], 'area' => $first['area'], 'icon' => '🏪', 'district' => $first['district'], 'url' => $first['seller_url'],
            'upazila' => $first['seller_upazila'],
        ] : ShopCatalog::sampleSeller(SampleCatalog::seller($first['seller_slug']));
        $ok = array_filter($lines, fn (array $l) => $l['ok']);
        // Goods the buyer fetches from the seller cost no delivery.
        $sent = array_filter($ok, fn (array $l) => $l['product']['scope'] !== 'pickup');
        $subtotal = (int) array_sum(array_column($ok, 'total_paisa'));
        $out = ['lines' => $lines, 'seller' => $seller, 'live' => $first['live'], 'subtotal_paisa' => $subtotal, 'subtotal' => intdiv($subtotal, 100), 'tier' => null, 'free' => false, 'delivery' => null];

        if ($district === null) {
            return $out;
        }

        $out['tier'] = $ok !== [] && $sent === [] ? 'pickup' : Locations::tier((string) $seller['district'], $district, $seller['upazila'], $upazila);

        if ($out['tier'] === 'pickup') {
            return ['delivery' => 0, 'free' => true] + $out;
        }

        if ($sent !== []) {
            $from = ShopRules::freeFrom();
            $out['free'] = $from !== null && $subtotal >= $from * 100;
            $out['delivery'] = $out['free'] ? 0 : ShopRules::charge($out['tier']) * (ShopRules::get('basis') === 'item' ? count($sent) : 1);
        }

        return $out;
    }
}
