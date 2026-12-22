<?php

namespace App\Modules\Listings\Support;

use App\Modules\Items\Models\Item;
use App\Modules\OnlineStock\Models\OnlineAllotment;
use App\Modules\OnlineStock\Models\StockReservation;
use App\Modules\PriceLists\Models\PriceList;
use App\Modules\PriceLists\Models\PriceListLine;
use App\Modules\Sellers\Models\SellerLicence;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Models\SellerStore;

/**
 * M15.12 Changes elsewhere that an online product must follow at once: the
 * product itself (price, archived), the online quantity, goods kept for an
 * order, price lists, and the seller's standing. Stock movements call
 * ListingRefresh from StockService. Registered in AppServiceProvider.
 * Added by hand (batch 12).
 */
final class ListingWatch
{
    public static function register(): void
    {
        Item::updated(fn (Item $item) => ListingRefresh::touched((string) $item->business_id, [(string) $item->getKey()]));
        OnlineAllotment::saved(fn (OnlineAllotment $a) => ListingRefresh::touched((string) $a->business_id, [(string) $a->item_id]));
        StockReservation::saved(fn (StockReservation $r) => ListingRefresh::touched((string) $r->business_id, [(string) $r->item_id]));
        PriceListLine::saved(fn (PriceListLine $l) => ListingRefresh::touched((string) $l->business_id, [(string) $l->item_id]));
        PriceList::saved(fn (PriceList $l) => ListingRefresh::touched((string) $l->business_id));
        PriceList::deleted(fn (PriceList $l) => ListingRefresh::touched((string) $l->business_id));

        foreach ([SellerProfile::class, SellerLicence::class, SellerStore::class] as $model) {
            $model::saved(fn () => PublicListings::forget());
        }
    }
}
