<?php

namespace App\Modules\BigListings\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\BigListings\Models\BigBrand;
use App\Modules\BigListings\Models\BigKind;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\Listings;
use App\Modules\Listings\Support\ListingSettings;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Sellers\Support\WordMatch;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Site\ShopCategories;
use Illuminate\Support\Facades\DB;

/**
 * M15.14 Vehicles and big machines in the shop. One is an online listing of
 * kind "big" (photos, states, the admin's look and the public address are
 * those of every listing) with its facts in big_listings. It never goes into
 * the bag, no stock is counted for it, and HisabDali takes no money for it.
 * This is the only place that writes the facts, apart from the days it is
 * shown (BigTerms). Added by hand (batch 17).
 */
final class BigListings
{
    /** What buyers read: a change is looked at again like other words. */
    private const WORDS = ['big_kind_id', 'big_brand_id', 'brand_text', 'model', 'made_year', 'km', 'condition', 'past', 'registration_shown'];

    public static function of(OnlineListing $listing): BigListing
    {
        return BigListing::query()->where('online_listing_id', $listing->getKey())->with(['bigKind', 'bigBrand'])->firstOrFail();
    }

    /** Goods of this category are never put into the bag. */
    public static function isBig(?ProductCategory $category): bool
    {
        return $category !== null && $category->isBigThing();
    }

    /** Shop categories a vehicle or machine can stand in. @return array<string, string> id => name */
    public static function categoryOptions(): array
    {
        return array_intersect_key(ShopCategories::options(), array_flip(self::categoryIds()));
    }

    /** Shop categories of ordinary goods. @return array<string, string> id => name */
    public static function otherCategoryOptions(): array
    {
        return array_diff_key(ShopCategories::options(), array_flip(self::categoryIds()));
    }

    /**
     * @param  array<string, mixed>  $words  name, name_en, category_id, description
     * @param  array<string, mixed>  $facts  fillable fields of BigListing
     * @param  string|null  $number  a new registration number; null leaves the one that is kept
     *
     * @throws BigListingException
     */
    public static function save(Business $business, ?OnlineListing $listing, array $words, array $facts, ?string $number, ?string $userId): OnlineListing
    {
        $new = $listing === null;
        $changed = false;

        $saved = DB::transaction(function () use ($business, $listing, $words, $facts, $number, $userId, $new, &$changed) {
            $row = $new ? new OnlineListing : OnlineListing::query()->withoutGlobalScope('business')->whereKey($listing->getKey())->lockForUpdate()->firstOrFail();
            $big = $new ? new BigListing : BigListing::query()->where('online_listing_id', $row->getKey())->lockForUpdate()->firstOrFail();

            if (! $new && ! $row->isEditable()) {
                throw new BigListingException('in_review');
            }

            if (! self::isBig(ProductCategory::query()->with('parent')->find($words['category_id']))) {
                throw new BigListingException('category', field: 'category_id');
            }

            if (filled($facts['item_id'] ?? null) && ! Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($facts['item_id'])->exists()) {
                throw new BigListingException('item', field: 'item_id');
            }

            $big->fill(self::tidy($facts));

            if ($big->registration !== 'yes') {
                $big->forceFill(['registration_no' => null, 'registration_shown' => null]);
            } elseif (filled($number)) {
                $big->forceFill(['registration_no' => $number, 'registration_shown' => Registration::shown((string) $number)]);
            }

            foreach (['name' => $words['name'], 'name_en' => $words['name_en'] ?? '', 'description' => $words['description'] ?? '', 'model' => $big->model, 'brand_text' => $big->brand_text, 'view_place' => $big->view_place] as $field => $text) {
                if (Registration::isIn($big->registration_no, (string) $text)) {
                    throw new BigListingException('number_in_text', field: $field);
                }
            }

            $row->fill($words + ['return_rule' => 'none', 'sale_scope' => 'pickup']);

            if ($new) {
                $row->forceFill(['business_id' => $business->getKey(), 'kind' => OnlineListing::BIG, 'created_by' => $userId,
                    'stock_location_id' => (string) Stores::ensureDefault($business)->getKey(), 'slug' => Listings::slug($row)]);
            }

            $big->search_words = self::searchWords($big);
            $changed = ! $new && ($row->isDirty(['name', 'name_en', 'category_id', 'description']) || $big->isDirty(self::WORDS));
            $row->save();
            $big->forceFill(['business_id' => $business->getKey(), 'online_listing_id' => $row->getKey()])->save();

            Audit::record('commerce.seller.listing.'.($new ? 'created' : 'updated'), $row,
                summary: __('online_listings.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name], 'bn'),
                changes: $new ? [] : Audit::diff($row, ['price_paisa', 'hold_reason']) + Audit::diff($big), business: $business);

            return $row;
        });

        if ($new) {
            ListingRefresh::listing($business, $saved);
        } else {
            ListingStatus::afterEdit($business, $saved, $changed, $userId);
        }

        return $saved->refresh();
    }

    /**
     * What must be there before it can go online, for ListingStatus::missing().
     *
     * @return array<string, string>
     */
    public static function missing(OnlineListing $listing): array
    {
        $big = self::of($listing);
        $missing = [];
        $photos = (int) ListingSettings::get('min_photos');

        if ($big->isSold()) {
            $missing['sold'] = (string) __('big_listings.missing.sold');
        }

        if (mb_strlen(trim((string) $listing->description)) < (int) ListingSettings::get('min_description')) {
            $missing['description'] = (string) __('online_listings.missing.description');
        }

        if ($listing->photos()->count() < $photos) {
            $missing['photos'] = (string) __('online_listings.missing.photos', ['min' => Display::number($photos)]);
        }

        if ($big->condition === null) {
            $missing['condition'] = (string) __('big_listings.missing.condition');
        }

        if ($big->price_kind !== BigListing::ASK && $big->price_paisa === null) {
            $missing['price'] = (string) __('big_listings.missing.price');
        }

        if (self::mobile($big) === null) {
            $missing['mobile'] = (string) __('big_listings.missing.mobile');
        }

        return $missing;
    }

    /** What the rules for blocked words read besides the name and the description. */
    public static function words(OnlineListing $listing): string
    {
        $big = self::of($listing);

        return implode(' ', array_filter([$big->brandName(), $big->model]));
    }

    /** The number a buyer calls: the listing's own, else the one the seller shows on the store page. Never the owner's own number. */
    public static function mobile(BigListing $big): ?string
    {
        $store = filled($big->call_mobile) ? null : SellerStore::query()->where('business_id', $big->business_id)->first();

        return $big->call_mobile ?: ($store?->show_phone && filled($store->phone) ? (string) $store->phone : null);
    }

    /** Only a draft nobody paid for is deleted. @throws BigListingException|\App\Modules\Listings\Support\ListingException */
    public static function delete(Business $business, OnlineListing $listing): void
    {
        if (self::of($listing)->fees()->exists()) {
            throw new BigListingException('has_fee');
        }

        Listings::delete($business, $listing);
    }

    /** The seller sold it: off the shop, and whoever wanted to come hears it. */
    public static function sold(Business $business, OnlineListing $listing, ?string $userId): void
    {
        DB::transaction(function () use ($business, $listing, $userId) {
            $row = OnlineListing::query()->withoutGlobalScope('business')->whereKey($listing->getKey())->lockForUpdate()->firstOrFail();
            $big = BigListing::query()->where('online_listing_id', $row->getKey())->lockForUpdate()->firstOrFail();

            if ($big->isSold()) {
                throw new BigListingException('sold_already');
            }

            $big->forceFill(['sold_at' => now()])->save();
            Audit::record('commerce.seller.listing.sold', $row, summary: __('big_listings.audit.sold', ['name' => $row->name], 'bn'), business: $business);

            if (in_array($row->status, [OnlineListing::LIVE, OnlineListing::IN_REVIEW], true)) {
                ListingStatus::pause($business, $row, $userId);
            }
        });

        $listing->refresh();
        Viewings::closeFor($listing, 'sold');
    }

    /** Not sold after all: it can be put online again. */
    public static function notSold(Business $business, OnlineListing $listing): void
    {
        $done = BigListing::query()->where('online_listing_id', $listing->getKey())->whereNotNull('sold_at')->update(['sold_at' => null, 'updated_at' => now()]);

        if ($done === 0) {
            throw new BigListingException('not_sold');
        }

        Audit::record('commerce.seller.listing.not_sold', $listing, summary: __('big_listings.audit.not_sold', ['name' => $listing->name], 'bn'), business: $business);
    }

    /**
     * The product the ordinary sale (M12) is written with: the one chosen,
     * else one of the same name, else a new one without counted stock.
     */
    public static function itemFor(Business $business, OnlineListing $listing): Item
    {
        return DB::transaction(function () use ($business, $listing) {
            $big = BigListing::query()->where('online_listing_id', $listing->getKey())->lockForUpdate()->firstOrFail();
            $mine = fn () => Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE);
            $item = $big->item_id === null ? null : $mine()->find($big->item_id);
            $item ??= $mine()->where('category_id', $listing->category_id)->get()->first(fn (Item $i) => Item::normalizeName($i->name) === Item::normalizeName($listing->name));

            if ($item === null) {
                $item = new Item(['item_type' => 'goods', 'name' => $listing->name, 'name_en' => $listing->name_en, 'category_id' => $listing->category_id,
                    'base_unit_id' => Unit::query()->where('key', 'piece')->value('id'), 'sell_price' => $big->price_paisa === null ? null : Money::toTaka($big->price_paisa), 'track_stock' => false]);
                $item->forceFill(['business_id' => $business->getKey()])->save();
            }

            $big->forceFill(['item_id' => $item->getKey()])->save();

            return $item;
        });
    }

    /** What stood in a category as ordinary goods, when the admin makes it one of big things. The migration does the same for "vehicles". */
    public static function adopt(ProductCategory $category): int
    {
        $ids = [(string) $category->getKey(), ...$category->children()->pluck('id')->map(strval(...))->all()];
        $listings = OnlineListing::query()->withoutGlobalScope('business')->whereIn('category_id', $ids)->where('kind', OnlineListing::ITEM)->with('business')->get();
        $kind = BigKind::query()->firstOrCreate(['key' => 'other'], ['name_bn' => 'অন্যান্য', 'name_en' => 'Other', 'sort' => 999]);

        foreach ($listings as $listing) {
            DB::transaction(function () use ($listing, $kind) {
                $row = OnlineListing::query()->withoutGlobalScope('business')->whereKey($listing->getKey())->lockForUpdate()->firstOrFail();
                $big = (new BigListing)->fill(['big_kind_id' => $kind->getKey(), 'price_kind' => $row->price_paisa === null ? BigListing::ASK : BigListing::FIXED, 'price_paisa' => $row->price_paisa,
                    'item_id' => OnlineListingVariant::withoutGlobalScope('business')->where('online_listing_id', $row->getKey())->orderBy('sort')->value('item_id')]);
                $big->setRelation('bigKind', $kind);
                $big->forceFill(['business_id' => $row->business_id, 'online_listing_id' => $row->getKey(), 'on_since' => $row->isLive() ? ($row->live_at ?? now()) : null, 'search_words' => self::searchWords($big)])->save();
                $row->forceFill(['kind' => OnlineListing::BIG, 'sale_scope' => 'pickup'])->save();
            });

            if ($listing->business !== null) {
                ListingRefresh::listing($listing->business, $listing->refresh());
            }
        }

        PublicListings::forget();

        return $listings->count();
    }

    /** Vehicles and machines in a category or under it: then it stays one of big things. */
    public static function inCategory(ProductCategory $category): bool
    {
        return OnlineListing::query()->withoutGlobalScope('business')->where('kind', OnlineListing::BIG)
            ->whereIn('category_id', [(string) $category->getKey(), ...$category->children()->pluck('id')->map(strval(...))->all()])->exists();
    }

    /** @return list<string> */
    private static function categoryIds(): array
    {
        return ProductCategory::query()->where('is_big', true)->orWhereHas('parent', fn ($q) => $q->where('is_big', true))->pluck('id')->map(strval(...))->all();
    }

    /** Facts that belong to another choice are left out. */
    private static function tidy(array $facts): array
    {
        $kind = BigKind::query()->findOrFail($facts['big_kind_id']);

        if (! $kind->has_papers) {
            $facts = array_replace($facts, ['registration' => 'none', 'fitness' => 'none', 'tax_token' => 'none']);
        }

        return array_replace($facts, [
            'brand_text' => filled($facts['big_brand_id'] ?? null) ? null : ($facts['brand_text'] ?? null),
            'fitness_until' => $facts['fitness'] === 'yes' ? ($facts['fitness_until'] ?? null) : null,
            'tax_until' => $facts['tax_token'] === 'yes' ? ($facts['tax_until'] ?? null) : null,
            'price_paisa' => $facts['price_kind'] === BigListing::ASK ? null : ($facts['price_paisa'] ?? null),
            'view_days' => array_values((array) ($facts['view_days'] ?? [])) ?: null,
        ]);
    }

    private static function searchWords(BigListing $big): string
    {
        $kind = BigKind::query()->find($big->big_kind_id);
        $brand = $big->big_brand_id === null ? null : BigBrand::query()->find($big->big_brand_id);

        return mb_substr(WordMatch::clean(implode(' ', array_filter([$kind?->name_bn, $kind?->name_en, $brand?->name_bn, $brand?->name_en, $big->brand_text, $big->model, $big->made_year]))), 0, 400);
    }
}
