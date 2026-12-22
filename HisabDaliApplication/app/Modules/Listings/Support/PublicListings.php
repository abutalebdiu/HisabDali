<?php

namespace App\Modules\Listings\Support;

use App\Models\Business;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Sellers\Support\Sellers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * What buyers may see (M16, M17 ask only this): listings that are on, not
 * held, of sellers who may sell now (Sellers::canPublish). The shop's lists
 * use query(); a product's own page and an order use find(), which asks
 * about that seller again. Added by hand (batch 12).
 */
final class PublicListings
{
    private const CACHE = 'listings.sellers';

    /** Listings on sale, with what a card needs. Never select on the business scope: buyers have no open business. */
    public static function query(): Builder
    {
        return OnlineListing::query()->withoutGlobalScope('business')->onSale()
            ->whereIn('online_listings.business_id', self::sellerIds())
            ->with(['category.parent', 'photos', 'variants.item.baseUnit', 'variants.item.packUnit', 'variants.unit', 'variants.tiers', 'big.bigKind', 'big.bigBrand', 'business', 'ratingSum']);
    }

    /** One listing a buyer may open and order, or null. */
    public static function find(string $slug): ?OnlineListing
    {
        $listing = OnlineListing::query()->withoutGlobalScope('business')->onSale()->where('slug', $slug)
            ->with(['category.parent', 'photos', 'variants.item.baseUnit', 'variants.item.packUnit', 'variants.unit', 'variants.tiers', 'big.bigKind', 'big.bigBrand', 'business', 'ratingSum'])->first();

        return $listing !== null && $listing->business !== null && Sellers::canPublish($listing->business) ? $listing : null;
    }

    /**
     * Businesses that have a listing on and may sell now. Kept for a minute
     * and forgotten when a seller's standing changes.
     *
     * @return list<string>
     */
    public static function sellerIds(): array
    {
        return Cache::remember(self::CACHE, (int) ListingSettings::get('sellers_cache_seconds'), function () {
            if (! Schema::hasTable('online_listings')) {
                return [];
            }

            $ids = OnlineListing::query()->withoutGlobalScope('business')->onSale()->distinct()->pluck('business_id')->all();

            return Business::query()->whereKey($ids)->get()
                ->filter(fn (Business $b) => Sellers::canPublish($b))->map(fn (Business $b) => (string) $b->getKey())->values()->all();
        });
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    /**
     * The seller as a buyer sees them: the store page's name and place, or
     * the business's own while there is no page. "slug" only when the page
     * is public.
     *
     * @return array{business_id: string, name: string, slug: ?string, district: ?string, upazila: ?string, since: int, logo: bool, store: ?SellerStore}
     */
    public static function seller(Business $business): array
    {
        $store = SellerStore::query()->where('business_id', $business->getKey())->first();

        return [
            'business_id' => (string) $business->getKey(),
            'name' => (string) ($store?->name ?: $business->name),
            'slug' => $store?->is_published ? (string) $store->slug : null,
            'district' => $store?->district ?: $business->district,
            'upazila' => $store?->upazila ?: $business->upazila,
            'since' => (int) $business->created_at?->timezone('Asia/Dhaka')->format('Y'),
            'logo' => $store?->logo_path !== null,
            'store' => $store,
        ];
    }
}
