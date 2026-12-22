<?php

namespace App\Modules\SellerOrders\Support;

use App\Models\Business;
use App\Modules\Delivery\Support\DeliveryClasses;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Models\SellerDeliveryRule;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;

/**
 * M15.06 The ways one seller's goods can reach one buyer, with the charge.
 * The product page, the cart and the order ask here, so a buyer only sees
 * what works for their place:
 *
 *  - delivery: the seller sends goods, the place is inside the shop's area
 *    and every product's own sale area (M15.13), and its district is not
 *    one the seller leaves out;
 *  - pickup: the seller has it on. The buyer comes, so the place does not
 *    matter; a product for sale at the shop only (sale_scope "pickup") can
 *    be got this way alone.
 *
 * The kind of goods (M19.01, DeliveryClasses, batch 14) can rule out either:
 * vegetables stay in the seller's district, pesticide is not sent with food.
 *
 * The charge is the admin's for the tier (ShopRules, M19.08), or the
 * seller's own lower one; per order or per product as the admin chose; free
 * from the admin's amount or the seller's own. Added by hand (batch 12).
 */
final class DeliveryOptions
{
    /**
     * @param  OnlineListing|iterable<OnlineListing>  $listings  what is in the bag from this seller, one entry per line
     * @param  string|null  $district  the buyer's district key; null = not known yet: delivery comes with needs_place and no charge
     * @param  int  $subtotalPaisa  price of those goods
     * @param  int  $milliKg  what they weigh, thousandths of a kg, 0 = not known (M19.08, ParcelWeight)
     * @return array<string, array<string, mixed>> "delivery" => method, tier, charge_paisa, heavy_paisa (extra for heavy goods, part of the charge), full_paisa, free_by (shop, seller, null),
     *                                             free_from_paisa, ready_hours, needs_place; "pickup" => method, charge_paisa, place,
     *                                             days, opens, closes, note, ready_hours. Empty when nothing works.
     */
    public static function for(Business $business, OnlineListing|iterable $listings, ?string $district, ?string $upazila = null, int $subtotalPaisa = 0, int $milliKg = 0): array
    {
        $listings = $listings instanceof OnlineListing ? [$listings] : [...$listings];
        $rule = DeliveryRules::for($business);
        $out = [];

        if ($listings !== [] && self::whyNoDelivery($business, $listings, $district, $rule) === null) {
            $out['delivery'] = self::delivery($business, $rule, count($listings), $district, $upazila, $subtotalPaisa, $milliKg);
        }

        if ($listings !== [] && $rule->pickup && DeliveryClasses::mayFetch($listings)) {
            $out['pickup'] = [
                'method' => SellerOrder::PICKUP,
                'charge_paisa' => 0,
                'place' => $rule->pickup_place,
                'days' => array_values((array) $rule->pickup_days),
                'opens' => $rule->pickup_opens,
                'closes' => $rule->pickup_closes,
                'note' => $rule->pickup_note,
                'ready_hours' => (int) $rule->ready_hours,
            ];
        }

        return $out;
    }

    /**
     * Why these goods cannot be sent to a district (lang seller_order.no_delivery.*):
     * off, no_place (the seller gave no district), listing (a product's own
     * area), area (the shop's), not_served, or the kind of goods: class,
     * class_far, class_together (M19.01); null when they can.
     *
     * @param  iterable<OnlineListing>  $listings
     */
    public static function whyNoDelivery(Business $business, iterable $listings, ?string $district, ?SellerDeliveryRule $rule = null): ?string
    {
        $rule ??= DeliveryRules::for($business);
        $listings = [...$listings];

        if (! $rule->sends) {
            return 'off';
        }

        foreach ($listings as $listing) {
            if ($listing->sale_scope === 'pickup') {
                return 'listing';
            }
        }

        $from = PublicListings::seller($business)['district'];

        if (Locations::district($from) === null) {
            return 'no_place';
        }

        if ($district === null) {
            return DeliveryClasses::whyNotSent($listings, null);
        }

        if (Locations::district($district) === null) {
            return 'area';
        }

        foreach ($listings as $listing) {
            if (! Locations::reaches((string) $listing->sale_scope, $from, $district)) {
                return 'listing';
            }
        }

        return match (true) {
            ! Locations::reaches((string) $rule->widest_scope, $from, $district) => 'area',
            in_array($district, (array) $rule->not_served, true) => 'not_served',
            default => DeliveryClasses::whyNotSent($listings, $district === $from),
        };
    }

    /** @return array<string, mixed> */
    private static function delivery(Business $business, SellerDeliveryRule $rule, int $lines, ?string $district, ?string $upazila, int $subtotalPaisa, int $milliKg): array
    {
        $shopFree = ShopRules::freeFrom();
        $froms = array_filter([$shopFree, $rule->free_from], fn ($v) => $v !== null);
        $base = [
            'method' => SellerOrder::DELIVERY,
            'needs_place' => $district === null,
            'tier' => null,
            'charge_paisa' => null,
            'heavy_paisa' => 0,
            'full_paisa' => null,
            'free_by' => null,
            'free_from_paisa' => $froms === [] ? null : min($froms) * 100,
            'ready_hours' => (int) $rule->ready_hours,
        ];

        if ($district === null) {
            return $base;
        }

        $seller = PublicListings::seller($business);
        $tier = Locations::tier((string) $seller['district'], $district, self::upazilaNames($seller['district'], $seller['upazila']), $upazila);
        $full = $rule->chargeFor($tier) * 100 * (ShopRules::get('basis') === 'item' ? $lines : 1);
        $freeBy = match (true) {
            $shopFree !== null && $subtotalPaisa >= $shopFree * 100 => 'shop',
            $rule->free_from !== null && $subtotalPaisa >= $rule->free_from * 100 => 'seller',
            default => null,
        };

        // M19.08 (batch 15): heavy goods cost more, unless the seller leaves it; a free delivery covers it when the admin or the seller says so.
        $heavy = $rule->no_heavy ? 0 : ParcelWeight::extraPaisa($milliKg, $tier);
        $pays = $freeBy === null || ($freeBy === 'shop' && ShopRules::get('heavy_when_free')) ? $heavy : 0;

        return array_replace($base, [
            'tier' => $tier, 'charge_paisa' => ($freeBy !== null ? 0 : $full) + $pays, 'heavy_paisa' => $pays, 'full_paisa' => $full + $heavy, 'free_by' => $freeBy,
        ]);
    }

    /** Both names of the seller's upazila, as Locations::tier compares them. @return list<string>|null */
    private static function upazilaNames(?string $district, ?string $upazila): ?array
    {
        if (blank($upazila)) {
            return null;
        }

        foreach (Upazilas::of($district) as $names) {
            if (in_array($upazila, $names, true)) {
                return $names;
            }
        }

        return [(string) $upazila];
    }
}
