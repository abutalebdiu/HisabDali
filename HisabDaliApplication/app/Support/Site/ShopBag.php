<?php

namespace App\Support\Site;

use App\Models\Business;
use App\Modules\Coupons\Support\CouponCount;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\ListingStock;
use App\Modules\PriceOffers\Support\Deals;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOffers\Support\ShopOffers;
use App\Modules\Stock\Support\Num;
use App\Support\Display;

/**
 * M16.01, M17.01 What is in the buyer's bag, worked out from key =>
 * quantity (kept by App\Modules\ShopOrders\Support\Cart). A sample's key is
 * its slug and its quantity a whole number; a seller's own product is
 * "slug~row" with a quantity in the row's unit, up to 3 decimals. Nothing
 * about price or stock is kept: every look at the bag asks ListingPrices,
 * ListingStock and DeliveryOptions again, so a changed price, a wholesale
 * step, an empty shelf or a new charge shows at once. Added by hand (batch
 * 12), one order per seller with delivery or pickup in batch 13. A price the
 * signed-in buyer agreed on with the seller counts for exactly the agreed
 * quantity (Deals, M16.05, batch 17).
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
        // A vehicle or big machine is never in the bag (M15.14).
        $row = $listing === null || $listing->isBig() ? null : ($variantId !== null ? $listing->variants->firstWhere('id', $variantId)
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
     * The whole bag, one sub-order per seller (M19.08), each with the ways
     * its goods can reach the buyer (M15.06) and the one that is chosen.
     * Lines that cannot reach the buyer's district, or have an error, are
     * marked and left out of the money; without a district the charge of a
     * delivery is left open.
     *
     * Money is in paisa in the *_paisa keys; the same in whole taka without
     * the ending is exact for sample products only.
     *
     * @param  array<string, int|string>  $items
     * @param  array<string, string>  $methods  seller_key => "delivery" or "pickup", as the buyer chose
     * @return array<string, mixed> with "gone": keys of products that are no longer sold; "samples": lines that can be looked at but not ordered
     */
    public static function make(array $items, ?string $district = null, ?string $upazila = null, array $methods = []): array
    {
        $district = Locations::district($district) !== null ? $district : null;
        $lines = [];
        $gone = [];
        $deals = $items === [] ? [] : Deals::live();

        foreach ($items as $key => $qty) {
            $line = self::line((string) $key, $qty, $district, $deals);
            $line === null ? $gone[] = (string) $key : $lines[] = $line;
        }

        $groups = [];
        foreach ($lines as $line) {
            $groups[$line['product']['seller_key']]['lines'][] = $line;
        }

        foreach ($groups as $key => &$group) {
            $group = $group['lines'][0]['product']['live'] ? self::liveGroup($group['lines'], $district, $upazila, $methods[$key] ?? null)
                : self::group($group['lines'], $district, $upazila);
        }
        unset($group);

        // M21.01 (batch 18): the codes the buyer typed make one unit of some lines cheaper; those parts are worked out again.
        $coupons = CouponCount::plan($groups);
        foreach ($coupons['groups'] as $key => $part) {
            $group = self::liveGroup(array_map(fn (array $l) => ['coupon_unit' => $part['units'][$l['key']] ?? 0] + $l, $groups[$key]['lines']), $district, $upazila, $methods[$key] ?? null);
            $groups[$key] = ['coupon' => ['coupon' => $part['coupon'], 'code' => (string) $part['coupon']->code, 'off_paisa' => $part['off_paisa']]] + $group;
        }

        $sum = ['subtotal_paisa' => 0, 'vat_paisa' => 0, 'delivery_paisa' => 0];
        $open = $lines === [];
        foreach ($groups as &$group) {
            $group += ['coupon' => null];
            $open = $open || $group['delivery_paisa'] === null;
            foreach (array_keys($sum) as $part) {
                $sum[$part] += (int) $group[$part];
            }
        }
        unset($group);

        $total = array_sum($sum);

        return [
            'lines' => $lines, 'groups' => $groups, 'district' => $district, 'gone' => $gone,
            'count' => (int) array_sum(array_map(fn (array $l) => $l['product']['live'] ? 1 : $l['qty'], array_filter($lines, fn (array $l) => $l['ok']))),
            'subtotal_paisa' => $sum['subtotal_paisa'], 'subtotal' => intdiv($sum['subtotal_paisa'], 100), 'vat_paisa' => $sum['vat_paisa'],
            'delivery_paisa' => $open ? null : $sum['delivery_paisa'], 'delivery' => $open ? null : intdiv($sum['delivery_paisa'], 100),
            // At least one seller sends goods, so an address is needed.
            'sends' => collect($groups)->contains(fn (array $g) => $g['method'] === SellerOrder::DELIVERY),
            'blocked' => count(array_filter($lines, fn (array $l) => ! $l['reaches'])),
            'problems' => count(array_filter($lines, fn (array $l) => $l['reaches'] && $l['error'] !== null)) + count(array_filter($groups, fn (array $g) => $g['error'] !== null)),
            'samples' => count(array_filter($lines, fn (array $l) => ! $l['product']['live'])),
            'total_paisa' => $total, 'total' => intdiv($total, 100),
            // What the codes take off, already out of the sums above; and what is to be said about each code.
            'coupon_paisa' => (int) array_sum(array_map(fn (array $g) => $g['coupon']['off_paisa'] ?? 0, $groups)), 'codes' => $coupons['codes'],
        ];
    }

    /** One line, or null when the product is not sold any more. "deal": the agreed price it has now, "deal_other": one for another quantity. @param array<string, array<string, mixed>> $deals */
    private static function line(string $key, mixed $qty, ?string $district, array $deals): ?array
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
            $deal = $deals[Deals::key($variantId, $milli)] ?? null;
            // The shop may have become cheaper than what was agreed.
            $deal = $deal !== null && $quote['rate_paisa'] !== null && $deal['rate_paisa'] < $quote['rate_paisa'] ? $deal : null;
            if ($deal !== null) {
                $quote = array_replace($quote, ['rate_paisa' => $deal['rate_paisa'], 'amount_paisa' => Num::mulDiv($deal['rate_paisa'], $milli, 1000), 'tier' => null, 'offer' => null]);
            }
            $product = ShopCatalog::product($listing);
            // The unit and price of this row, not of the cheapest one.
            $product = array_replace($product, [
                'unit' => ['bn' => (string) $row->unit?->name_bn, 'en' => (string) $row->unit?->name_en],
                'price_paisa' => (int) ($quote['rate_paisa'] ?? $quote['base_paisa']),
                'before_paisa' => $quote['offer'] === null ? null : (int) $quote['base_paisa'],
                'offer' => $quote['offer'] === null ? null : ['name' => (string) $quote['offer']->name, 'until' => $quote['offer']->ends_on, 'percent' => ShopOffers::percentOff((int) $quote['base_paisa'], (int) $quote['rate_paisa'])],
            ]);
            $reaches = ShopCatalog::canReach($product, $district);

            return [
                'key' => $key, 'product' => $product, 'business' => $listing->business, 'listing' => $listing, 'row' => $product['rows'] > 1 ? $row->title() : null,
                'qty' => Num::format($milli, 3), 'qty_text' => $row->qtyText(Num::format($milli, 3)), 'wholesale' => $quote['tier'] !== null,
                'total_paisa' => (int) $quote['amount_paisa'], 'total' => intdiv((int) $quote['amount_paisa'], 100),
                'reaches' => $reaches, 'error' => $quote['error'], 'ok' => $reaches && $quote['error'] === null,
                'deal' => $deal, 'deal_other' => $deal !== null ? null : collect($deals)->first(fn (array $d) => $d['variant_id'] === $variantId && $d['qty'] !== $milli),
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
            'reaches' => $reaches, 'error' => null, 'ok' => $reaches, 'deal' => null, 'deal_other' => null,
        ];
    }

    /** A line of the bag as SellerOrders wants it. @return array{variant_id: ?string, qty: int, rate_paisa: ?int, coupon_off_paisa: int} */
    public static function orderLine(array $line): array
    {
        return ['variant_id' => self::split($line['key'])[1], 'qty' => Num::parse((string) $line['qty'], Num::QTY), 'rate_paisa' => $line['deal']['rate_paisa'] ?? null, 'coupon_off_paisa' => (int) ($line['coupon_unit'] ?? 0)];
    }

    /**
     * One real seller's part: checked, priced and charged by the same
     * service that makes the order (SellerOrders::quote), so what the buyer
     * sees is what they are asked to pay.
     */
    private static function liveGroup(array $lines, ?string $district, ?string $upazila, ?string $wanted): array
    {
        $first = $lines[0]['product'];
        /** @var Business $business */
        $business = $lines[0]['business'];
        $ok = array_values(array_filter($lines, fn (array $l) => $l['ok']));
        $out = [
            'lines' => $lines, 'live' => true, 'business' => $business,
            'seller' => ['name' => $first['seller'], 'area' => $first['area'], 'icon' => '🏪', 'district' => $first['district'], 'url' => $first['seller_url'], 'upazila' => $first['seller_upazila']],
            'subtotal_paisa' => 0, 'subtotal' => 0, 'vat_paisa' => 0, 'methods' => [], 'method' => null, 'tier' => null, 'free' => false,
            'delivery_paisa' => $district === null ? null : 0, 'delivery' => $district === null ? null : 0, 'total_paisa' => null, 'error' => null,
        ];

        if ($ok === []) {
            return $out;
        }

        try {
            $quote = SellerOrders::quote($business, array_map(self::orderLine(...), $ok), ['district' => $district, 'upazila' => $upazila]);
        } catch (SellerOrderException $e) {
            return ['error' => $e->userMessage()] + $out;
        }

        $out = ['subtotal_paisa' => $quote['items_paisa'], 'subtotal' => intdiv($quote['items_paisa'], 100), 'vat_paisa' => $quote['vat_paisa'], 'methods' => $quote['methods']] + $out;

        if ($quote['methods'] === []) {
            return ['error' => (string) __('storefront.bag.no_way')] + $out;
        }

        $method = $wanted !== null && isset($quote['methods'][$wanted]) ? $wanted : (string) array_key_first($quote['methods']);
        $way = $quote['methods'][$method];
        $charge = $way['charge_paisa'];

        return [
            'method' => $method, 'tier' => $method === SellerOrder::PICKUP ? SellerOrder::PICKUP : $way['tier'], 'free' => $charge === 0,
            'delivery_paisa' => $charge, 'delivery' => $charge === null ? null : intdiv($charge, 100), 'total_paisa' => $way['total_paisa'],
        ] + $out;
    }

    /** One sample seller's part, with the admin's charges only. */
    private static function group(array $lines, ?string $district, ?string $upazila): array
    {
        $seller = ShopCatalog::sampleSeller(SampleCatalog::seller($lines[0]['product']['seller_slug']));
        $ok = array_filter($lines, fn (array $l) => $l['ok']);
        // Goods the buyer fetches from the seller cost no delivery.
        $sent = array_filter($ok, fn (array $l) => $l['product']['scope'] !== 'pickup');
        $subtotal = (int) array_sum(array_column($ok, 'total_paisa'));
        $out = [
            'lines' => $lines, 'seller' => $seller, 'live' => false, 'subtotal_paisa' => $subtotal, 'subtotal' => intdiv($subtotal, 100), 'vat_paisa' => 0,
            'methods' => [], 'method' => null, 'tier' => null, 'free' => false, 'delivery' => null, 'delivery_paisa' => null, 'total_paisa' => null, 'error' => null,
        ];

        if ($district === null) {
            return $out;
        }

        $out['tier'] = $ok !== [] && $sent === [] ? 'pickup' : Locations::tier((string) $seller['district'], $district, $seller['upazila'], $upazila);
        $charge = 0;

        if ($out['tier'] === 'pickup') {
            $out['free'] = true;
        } elseif ($sent !== []) {
            $from = ShopRules::freeFrom();
            $out['free'] = $from !== null && $subtotal >= $from * 100;
            $charge = $out['free'] ? 0 : ShopRules::charge($out['tier']) * (ShopRules::get('basis') === 'item' ? count($sent) : 1);
        }

        return ['delivery' => $charge, 'delivery_paisa' => $charge * 100, 'total_paisa' => $subtotal + $charge * 100] + $out;
    }
}
