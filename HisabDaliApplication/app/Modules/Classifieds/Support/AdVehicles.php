<?php

namespace App\Modules\Classifieds\Support;

use App\Modules\BigListings\Models\BigKind;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\IdentityChecks\Support\Identity;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Storefront\Support\ShopSellers;
use App\Modules\Storefront\Support\ShopWords;
use App\Support\Site\ShopCatalog;
use Illuminate\Database\Eloquent\Builder;

/**
 * M80.16 Vehicles stand in two places: those of showrooms and shops in the
 * shop (BigListings, M15.14), those of people here. This is the one place
 * that knows how the two say the same thing: which kinds of the shop belong
 * to which category here, and new, used abroad and used here. Year, km,
 * fuel, gear, engine, papers and past have the same codes on both sides
 * (AdCategorySeeder, BigListing). Nothing is copied: the lists read both.
 * Added by hand (batch 20).
 */
final class AdVehicles
{
    /** The main category here whose lists show those of the shop as well. */
    public const CATEGORY = 'vehicles';

    /** Sub-category here => kinds of the shop. */
    private const KINDS = [
        'cars' => ['car'], 'motorcycles' => ['motorcycle'], 'bicycles' => [], 'auto_rickshaws' => ['auto_rickshaw', 'easy_bike', 'rickshaw'],
        'buses' => ['micro', 'bus'], 'trucks' => ['truck', 'pickup'], 'tractors' => ['tractor', 'farm_machine'], 'vehicle_parts' => [],
    ];

    /** Kinds of the shop that are machines and no vehicles. */
    private const MACHINES = ['construction', 'generator'];

    /** Condition here => in the shop. */
    private const CONDITIONS = ['new' => 'new', 'used_abroad' => 'recondition', 'used_here' => 'used'];

    /** Fields with the same name and codes on both sides. */
    public const FIELDS = ['made_year', 'km', 'fuel', 'gear', 'cc', 'registration', 'fitness', 'tax_token', 'past'];

    /** Is this category, or the one above it, the one of vehicles? */
    public static function isOne(?AdCategory $category): bool
    {
        return $category !== null && ($category->key === self::CATEGORY || $category->parent?->key === self::CATEGORY);
    }

    /**
     * Vehicles of showrooms and shops that the same filters find, or null
     * when there can be none: another category, only people's ads, or
     * something chosen that the shop does not know of its vehicles. Without a
     * category only a search by words looks here.
     */
    public static function query(AdFilters $filters): ?Builder
    {
        if (! self::ready() || $filters->by === 'person' || ($filters->category === null ? $filters->words === '' : ! self::isOne($filters->category))
            || array_diff(array_keys($filters->details), self::FIELDS) !== []) {
            return null;
        }

        $kinds = self::kinds($filters->category);

        if ($kinds === []) {
            return null;
        }

        $big = BigListing::query()->select('online_listing_id')->whereIn('big_kind_id', $kinds)
            ->when($filters->condition !== null, fn (Builder $q) => $q->where('condition', self::CONDITIONS[$filters->condition] ?? ''))
            ->when($filters->brand !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('bigBrand', fn (Builder $b) => $b->where('name_en', $filters->brand))->orWhereRaw('lower(brand_text) = ?', [mb_strtolower((string) $filters->brand)])))
            ->when($filters->model !== null, fn (Builder $q) => $q->whereRaw('lower(model) like ?', ['%'.addcslashes(mb_strtolower((string) $filters->model), '%_\\').'%']));

        foreach ($filters->details as $field => $value) {
            if (is_string($value)) {
                $big->where($field, $value);

                continue;
            }

            $value['from'] === null || $big->where($field, '>=', $value['from']);
            $value['to'] === null || $big->where($field, '<=', $value['to']);
        }

        $query = self::words(self::onPlace(PublicListings::query()->setEagerLoads([])->where('online_listings.kind', OnlineListing::BIG)->whereIn('online_listings.id', $big), $filters), $filters);

        return $query->when($filters->verified, fn (Builder $q) => $q->whereExists(fn ($b) => $b->selectRaw('1')->from('businesses')->whereColumn('businesses.id', 'online_listings.business_id')->whereExists(Identity::verifiedQuery('businesses.owner_id'))))
            ->when($filters->min !== null, fn (Builder $q) => $q->where('online_listings.price_paisa', '>=', $filters->min * 100))
            ->when($filters->max !== null, fn (Builder $q) => $q->where('online_listings.price_paisa', '<=', $filters->max * 100));
    }

    /** How many stand in the shop in this place, by category here ("vehicles" is all of them). @return array<string, int> */
    public static function counts(AdFilters $place): array
    {
        if (! self::ready()) {
            return [];
        }

        $by = self::onPlace(PublicListings::query()->setEagerLoads([])->where('online_listings.kind', OnlineListing::BIG), $place)
            ->join('big_listings', 'big_listings.online_listing_id', '=', 'online_listings.id')->join('big_kinds', 'big_kinds.id', '=', 'big_listings.big_kind_id')
            ->groupBy('big_kinds.key')->selectRaw('big_kinds.key as kind, count(*) as total')->toBase()->pluck('total', 'kind')->except(self::MACHINES);
        $out = [self::CATEGORY => (int) $by->sum()];

        foreach (self::KINDS as $category => $kinds) {
            $out[$category] = (int) $by->only($kinds)->sum();
        }

        return $out;
    }

    /** The shop's sample vehicles, while samples are on and nothing was chosen that is not known of them. @return list<array<string, mixed>> as ShopCatalog gives them */
    public static function samples(AdFilters $filters): array
    {
        if ($filters->by === 'person' || $filters->condition !== null || ($filters->category === null ? $filters->words === '' : $filters->category->key !== self::CATEGORY)) {
            return [];
        }

        return self::samplesIn($filters, ShopCatalog::samples(null, $filters->words, ['big' => [], 'min' => $filters->min, 'max' => $filters->max] + ($filters->sort === 'new' ? [] : ['sort' => $filters->sort])));
    }

    /** @param list<array<string, mixed>>|null $found all of them when left out @return list<array<string, mixed>> those of this place */
    public static function samplesIn(AdFilters $place, ?array $found = null): array
    {
        return array_values(array_filter($found ?? ShopCatalog::samples(null, null, ['big' => []]), fn (array $p) => $place->isWholeCountry() || in_array($p['district'], $place->districts(), true)));
    }

    /** People's own vehicles on show, for the link on the shop's page of vehicles. */
    public static function ofPeople(): int
    {
        return Ad::query()->shown()->whereNull('ads.business_id')
            ->whereIn('ads.ad_category_id', AdCategory::query()->select('id')->where('key', self::CATEGORY)->orWhereIn('parent_id', AdCategory::query()->select('id')->where('key', self::CATEGORY)))->count();
    }

    // -------------------------------------------------------------- inside

    /** Ids of the shop's kinds behind a category here; one the admin added later stands under "vehicles". @return list<string> */
    private static function kinds(?AdCategory $category): array
    {
        return BigKind::query()->when($category === null || $category->key === self::CATEGORY,
            fn (Builder $q) => $q->whereNotIn('key', self::MACHINES), fn (Builder $q) => $q->whereIn('key', self::KINDS[$category->key] ?? []))->pluck('id')->map(strval(...))->all();
    }

    private static function onPlace(Builder $query, AdFilters $filters): Builder
    {
        if ($filters->isWholeCountry()) {
            return $query;
        }

        $districts = $filters->districts();

        return $query->whereIn('online_listings.business_id', ShopSellers::where(fn (array $s) => in_array($s['district'], $districts, true) && ($filters->upazila === null || $s['upazila'] === $filters->upazila) && ($filters->union === null || $s['union'] === $filters->union)));
    }

    /** The shop's own search, and the words of the categories here ("গাড়ি" finds a pickup) and of places. */
    private static function words(Builder $query, AdFilters $filters): Builder
    {
        $words = ShopWords::split($filters->words);

        if ($words === []) {
            return $query;
        }

        $known = AdWords::known();
        $keys = AdCategory::query()->whereKey(array_keys($known))->whereIn('key', [self::CATEGORY, ...array_keys(self::KINDS)])->pluck('key', 'id')->all();

        foreach ($words as $word) {
            $named = array_values(array_intersect_key($keys, array_flip(AdWords::categoriesOf($word, $known))));
            $kinds = in_array(self::CATEGORY, $named, true) ? BigKind::query()->whereNotIn('key', self::MACHINES)->pluck('id')->all()
                : BigKind::query()->whereIn('key', array_merge([], ...array_map(fn (string $k) => self::KINDS[$k] ?? [], $named)))->pluck('id')->all();
            [$districts, $upazilas, $unions] = AdWords::places($word);
            $sellers = $districts === [] && $upazilas === [] && $unions === [] ? [] : ShopSellers::where(fn (array $s) => in_array($s['district'], $districts, true) || in_array($s['upazila'], $upazilas, true) || in_array($s['union'], $unions, true));

            $query->where(fn (Builder $q) => $q->where(fn (Builder $w) => ShopWords::filter($w, $word))
                ->when($kinds !== [], fn (Builder $w) => $w->orWhereIn('online_listings.id', BigListing::query()->select('online_listing_id')->whereIn('big_kind_id', $kinds)))
                ->when($sellers !== [], fn (Builder $w) => $w->orWhereIn('online_listings.business_id', $sellers)));
        }

        return $query;
    }

    /** The website also opens before the shop has its tables. */
    private static function ready(): bool
    {
        return ListingRefresh::ready();
    }
}
