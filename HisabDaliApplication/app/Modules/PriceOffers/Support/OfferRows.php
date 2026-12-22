<?php

namespace App\Modules\PriceOffers\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Support\PublicListings;

/** M16.05 A shop's goods on sale as choices of a form: row id => "মসুর ডাল, ৳110 / কেজি". Added by hand (batch 17). */
final class OfferRows
{
    /** @return array<string, string> */
    public static function options(Business $business): array
    {
        $out = [];

        foreach (PublicListings::query()->where('online_listings.business_id', $business->getKey())->orderBy('online_listings.name')->limit((int) PriceOfferSettings::get('pick_products'))->get() as $listing) {
            if ($listing->isBig()) {
                continue;
            }

            foreach ($listing->variants as $variant) {
                $out[(string) $variant->id] = PriceOffers::nameOf($listing, $variant).($variant->price_now_paisa ? ', '.Money::show((int) $variant->price_now_paisa).' / '.$variant->unitLabel() : '');
            }
        }

        return $out;
    }
}
