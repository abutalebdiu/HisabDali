<?php

namespace App\Modules\Listings\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\PriceLists\Support\PriceBook;
use App\Modules\ShopOffers\Models\ShopOffer;
use App\Modules\ShopOffers\Support\OfferBook;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Carbon;

/**
 * M15.05 What a buyer pays: the seller's own online price, else the
 * product's price (the retail price list of M12.06, else its selling price)
 * in the unit it is sold in, less with the wholesale steps. Every page and
 * the cart ask here, so a price changed on the product counts at once.
 *
 *     $quote = ListingPrices::quote($business, $variant, 5000);   // 5 of its unit, thousandths
 *     $quote['error']          // null, or min, step, max, price (lang online_listings.quote.*)
 *     $quote['rate_paisa'], $quote['amount_paisa'], $quote['tier']
 *     $quote['base_paisa'], $quote['offer']   // the price without the seller's offer of today (M21.02), and that offer
 *
 * Quantities are thousandths of the row's unit, money whole paisa. Added by
 * hand (batch 12).
 */
final class ListingPrices
{
    /** One of the row's unit, before wholesale steps and offers; null when nobody gave a price. */
    public static function base(Business $business, OnlineListingVariant $variant): ?int
    {
        return $variant->price_paisa !== null ? (int) $variant->price_paisa : self::fromProduct($business, $variant);
    }

    /** The price the product itself gives (shown beside an empty price field). */
    public static function fromProduct(Business $business, OnlineListingVariant $variant): ?int
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $list = PriceBook::rate($business, (string) $variant->item_id, (string) $variant->unit_id, null, $today, kind: 'retail');

        if ($list !== null) {
            return $list['rate_paisa'];
        }

        $item = $variant->item;
        $factor = $item === null ? null : ItemUnits::factor($item, $business, (string) $variant->unit_id, $today);

        if ($factor === null || $item->sell_price === null) {
            return null;
        }

        $paisa = (int) PriceNow::sell($item, $factor, PriceNow::lines($business, [(string) $item->getKey()])->get((string) $item->getKey())); // batch 51: a ton at the price typed for a ton

        return $paisa > 0 ? $paisa : null;
    }

    /** That price with the offer of today, if one covers it (M21.02, batch 18). @return array{0: ?int, 1: ?ShopOffer} */
    public static function today(OnlineListingVariant $variant, ?int $base): array
    {
        $best = $base === null ? null : OfferBook::now()->best((string) $variant->business_id, (string) $variant->online_listing_id, $base);

        return $best === null ? [$base, null] : [$best['paisa'], $best['offer']];
    }

    /**
     * The price of one at a quantity.
     *
     * @return array{0: int, 1: ?array{min_qty: string, price_paisa: int}} rate, and the step that gave it
     */
    public static function rateAt(OnlineListingVariant $variant, int $base, int $qty): array
    {
        $step = null;

        foreach ($variant->tiers as $tier) {
            if ($qty >= Num::parse((string) $tier->min_qty, Num::QTY) && (int) $tier->price_paisa < $base) {
                $step = ['min_qty' => (string) $tier->min_qty, 'price_paisa' => (int) $tier->price_paisa];
            }
        }

        return [$step['price_paisa'] ?? $base, $step];
    }

    /**
     * @param  int  $qty  thousandths of the row's unit
     * @return array{error: ?string, values: array<string, string>, qty: int, rate_paisa: ?int, amount_paisa: ?int, base_paisa: ?int, tier: ?array{min_qty: string, price_paisa: int}, offer: ?ShopOffer}
     */
    public static function quote(Business $business, OnlineListingVariant $variant, int $qty): array
    {
        $base = self::base($business, $variant);
        [$error, $values] = self::problem($variant, $qty);
        $out = ['error' => $base === null ? 'price' : $error, 'values' => $values, 'qty' => $qty, 'rate_paisa' => null, 'amount_paisa' => null, 'base_paisa' => $base, 'tier' => null, 'offer' => null];

        if ($base === null || $qty <= 0) {
            return $out;
        }

        [$rate, $tier] = self::rateAt($variant, $base, $qty);
        [$less, $offer] = self::today($variant, $base);

        // The wholesale step or the offer, whichever is lower; never both.
        if ($offer !== null && $less < $rate) {
            return array_replace($out, ['rate_paisa' => $less, 'amount_paisa' => Num::mulDiv($less, $qty, 1000), 'offer' => $offer]);
        }

        return array_replace($out, ['rate_paisa' => $rate, 'amount_paisa' => Num::mulDiv($rate, $qty, 1000), 'tier' => $tier]);
    }

    /** What is wrong with a quantity: [reason, values], or [null, []]. @return array{0: ?string, 1: array<string, string>} */
    public static function problem(OnlineListingVariant $variant, int $qty): array
    {
        $min = Num::parse((string) $variant->min_order, Num::QTY);
        $step = max(1, Num::parse((string) $variant->order_step, Num::QTY));
        $max = $variant->max_order === null ? null : Num::parse((string) $variant->max_order, Num::QTY);

        return match (true) {
            $qty < $min => ['min', ['qty' => $variant->qtyText(Num::format($min, 3))]],
            $max !== null && $qty > $max => ['max', ['qty' => $variant->qtyText(Num::format($max, 3))]],
            ($qty - $min) % $step !== 0 => ['step', ['qty' => $variant->qtyText(Num::format($step, 3))]],
            default => [null, []],
        };
    }
}
