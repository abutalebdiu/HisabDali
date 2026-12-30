<?php

namespace App\Support\Site;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\BigListings\Support\BigCard;
use App\Modules\BigListings\Support\BigFilter;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingPhotos;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\ShopOffers\Support\OfferBook;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Modules\ShopOffers\Support\ShopOffers;
use App\Modules\ShopReviews\Support\RatingSums;
use App\Modules\ShopReviews\Support\ReviewSettings;
use App\Modules\Stock\Support\Num;
use App\Modules\Storefront\Support\ShopSellers;
use App\Modules\Storefront\Support\ShopWords;
use App\Modules\Storefront\Support\StorefrontSettings;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * M16.01 What the shop's pages show: the sellers' own online products
 * (PublicListings, read from the database page by page) and, only while
 * storefront.sample_products is on, the sample products after them. Every
 * page of the shop, the search and the bag ask here, never the two sources
 * themselves.
 *
 * A product is an array in the shape of SampleCatalog::products(), so one
 * card and one page draw both, plus:
 *
 *     live          true for a seller's own product
 *     id            its listing, null for a sample
 *     price_paisa   whole paisa, for sums and ShopCatalog::taka()
 *     price_from    it has rows with other prices ("from")
 *     photo         address of the small photo, or null (the icon stands in)
 *     seller_key    one sub-order of the bag per key
 *     seller_url    the seller's page, or null
 *     variant_id    the row a card's button takes; rows = how many there are
 *     min_order     "১০ কেজি" when a buyer must take more than one, else null
 *     scope         how far it goes: its own sale area, not wider than its seller sends
 *     sending       the seller's row of ShopSellers, null for a sample; canReach() asks it
 *
 * Names keep both languages; ::t() of SampleCatalog picks one. Added by hand
 * (batch 12); batch 13: search words, more filters, nearest first, and the
 * sellers' own delivery rules in what reaches a buyer (M16.02, M16.06).
 */
final class ShopCatalog
{
    /** Orders of the product list. */
    public const SORTS = ['popular', 'near', 'new', 'price_low', 'price_high', 'rating'];

    // ------------------------------------------------------------ products

    /** One product a buyer may open now, or null. */
    public static function find(string $slug): ?array
    {
        $listing = self::listing($slug);

        if ($listing !== null) {
            return self::product($listing);
        }

        $sample = StorefrontSettings::samples() ? SampleCatalog::find($slug) : null;

        return $sample === null ? null : self::sample($sample);
    }

    /** The seller's own product behind an address, or null. */
    public static function listing(string $slug): ?OnlineListing
    {
        return self::ready() ? PublicListings::find($slug) : null;
    }

    /**
     * One page of products: the real ones in the chosen order, then the
     * samples.
     *
     * Prices are in taka; areas (English names) and upazila ("bogura:শেরপুর")
     * say where the seller is, union (Bangla name) which part of that upazila;
     * reach is the buyer's district; near is the buyer's district, upazila and
     * union, for the order "near".
     *
     * @param  array{sort?: string, min?: ?int, max?: ?int, areas?: list<string>, upazila?: ?string, union?: ?string, kinds?: list<string>, reach?: ?string, near?: array{0: string, 1: ?string, 2?: ?string}|null}  $filters
     */
    public static function search(?string $category = null, ?string $query = null, array $filters = [], ?int $page = null, ?int $perPage = null): LengthAwarePaginator
    {
        $perPage ??= max(1, (int) StorefrontSettings::get('per_page'));
        $page ??= Paginator::resolveCurrentPage();
        $real = self::query($category, $query, $filters);
        $count = $real === null ? 0 : (clone $real)->setEagerLoads([])->count();
        $samples = self::samples($category, $query, $filters);
        $from = ($page - 1) * $perPage;

        $products = $real === null || $from >= $count ? [] : self::products(self::sorted($real, $filters['sort'] ?? 'popular', $filters['near'] ?? null, $query)->offset($from)->limit($perPage)->get());

        if (count($products) < $perPage) {
            array_push($products, ...array_slice($samples, max(0, $from - $count), $perPage - count($products)));
        }

        return (new LengthAwarePaginator($products, $count + count($samples), $perPage, $page, ['path' => Paginator::resolveCurrentPath()]))->withQueryString();
    }

    /** How many products a filter finds. */
    public static function total(?string $category = null, ?string $query = null, array $filters = []): int
    {
        return (int) self::query($category, $query, $filters)?->setEagerLoads([])->count() + count(self::samples($category, $query, $filters));
    }

    /**
     * The first few of one block: real ones, then samples up to the same
     * number.
     *
     * @return list<array<string, mixed>>
     */
    public static function some(int $limit, ?string $category = null, array $filters = [], ?string $except = null): array
    {
        $real = self::query($category, null, $filters);
        $found = $real === null ? [] : self::products(self::sorted($real, $filters['sort'] ?? 'popular')
            ->when($except !== null, fn (Builder $q) => $q->where('online_listings.slug', '!=', $except))->limit($limit)->get());
        $samples = array_filter(self::samples($category, null, $filters), fn (array $p) => $p['slug'] !== $except);

        return array_slice([...$found, ...array_values($samples)], 0, $limit);
    }

    /**
     * Those of these listings that a filter finds, in the order given, a few
     * at most: the products in front (M21.03, batch 18).
     *
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    public static function among(array $ids, int $limit, ?string $category = null, ?string $words = null, array $filters = []): array
    {
        $real = $ids === [] ? null : self::query($category, $words, $filters);

        return $real === null ? [] : self::products($real->whereKey($ids)->orderByRaw('array_position(?::uuid[], online_listings.id)', ['{'.implode(',', $ids).'}'])->limit($limit)->get());
    }

    /** What is on offer today (M21.02), sold most first. @param array<string, mixed> $filters @return list<array<string, mixed>> */
    public static function onOffer(int $limit, array $filters = []): array
    {
        $real = $limit < 1 || ! PromotionSettings::get('offers_on') ? null : self::query(null, null, ['offer' => ''] + $filters);

        return $real === null ? [] : self::products(self::sorted($real, 'popular')->limit($limit)->get());
    }

    /** Products of one seller, a page at a time, for the store page (M15.03). */
    public static function ofSeller(Business $business): LengthAwarePaginator
    {
        $perPage = max(1, (int) StorefrontSettings::get('per_page'));

        if (! self::ready()) {
            return new LengthAwarePaginator([], 0, $perPage);
        }

        $page = self::sorted(PublicListings::query()->where('online_listings.business_id', $business->getKey()), 'new')->paginate($perPage)->withQueryString();

        return $page->setCollection(collect(self::products($page->getCollection())));
    }

    // ----------------------------------------------------------- front page

    /**
     * The blocks of the front page, for the buyer's district when it is
     * known. Everything that is empty is left out by the page.
     *
     * @return array<string, mixed>
     */
    public static function home(?string $district): array
    {
        $limit = fn (string $key) => max(0, (int) StorefrontSettings::get($key));
        $reach = ['reach' => $district];
        $counts = self::counts($district);
        $bag = fn (array $p) => SampleCatalog::inBag($p);

        $new = self::ready() ? self::products(self::sorted(self::query(null, null, $reach), 'new')->limit($limit('home_new'))->get()) : [];
        // Popular: what was sold most; the samples fill it up while there are any.
        $sold = self::ready() ? self::products(self::sorted(self::query(null, null, $reach)->where('online_listings.sold_count', '>', 0), 'popular')->limit($limit('home_popular'))->get()) : [];
        $samples = array_values(array_filter(self::samples(null, null, $reach), $bag));

        arsort($counts);
        $rows = [];
        foreach (array_keys(array_filter($counts)) as $slug) {
            if (count($rows) >= $limit('home_rows')) {
                break;
            }
            $products = ShopCategories::isBig($slug) ? [] : self::some($limit('home_row_products'), $slug, $reach);
            if ($products !== []) {
                $rows[] = ['category' => self::category($slug), 'products' => $products];
            }
        }

        return [
            'new' => $new,
            'popular' => array_slice([...$sold, ...$samples], 0, $limit('home_popular')),
            // Real offers first (M21.02, batch 18).
            'deals' => array_slice([...self::onOffer($limit('home_deals'), $reach), ...array_values(array_filter($samples, fn (array $p) => SampleCatalog::discount($p) >= 10))], 0, $limit('home_deals')),
            'rows' => $rows,
            'vehicles' => self::some($limit('home_vehicles'), null, $reach + ['big' => []]),
            'sellers' => self::sellers($limit('home_sellers')),
        ];
    }

    /** Sellers with a public page, the newest first, then the sample ones. @return list<array<string, mixed>> */
    public static function sellers(int $limit): array
    {
        $real = self::ready()
            ? SellerStore::query()->whereIn('business_id', PublicListings::sellerIds())->where('is_published', true)->with('business')->orderByDesc('published_at')->limit($limit)->get()
                ->filter(fn (SellerStore $s) => $s->business !== null)->map(fn (SellerStore $s) => self::seller(PublicListings::seller($s->business)))->values()->all()
            : [];
        $samples = StorefrontSettings::samples() ? array_map(self::sampleSeller(...), array_values(SampleCatalog::sellers())) : [];

        return array_slice([...$real, ...$samples], 0, $limit);
    }

    // ----------------------------------------------------------- categories

    /**
     * The categories the menus and the front page offer: those with a
     * product in them; all of them while the shop is empty.
     *
     * @return list<array{id: ?string, slug: string, bn: string, en: string, icon: string, scope: string}>
     */
    public static function categories(): array
    {
        $counts = array_filter(self::counts());
        $all = ShopCategories::all();
        $used = array_values(array_filter($all, fn (array $c) => isset($counts[$c['slug']])));

        return $used === [] ? $all : $used;
    }

    public static function category(?string $slug): ?array
    {
        return ShopCategories::find($slug) ?? SampleCatalog::category($slug);
    }

    /**
     * Products on sale in each category, those of its sub-categories
     * included; only those that reach a district when one is given. Kept for
     * a minute.
     *
     * @return array<string, int>
     */
    public static function counts(?string $reach = null): array
    {
        $reach = Locations::district($reach) === null ? null : $reach;
        $counts = self::kept('storefront.counts'.($reach === null ? '' : '.'.$reach), function () use ($reach) {
            $counts = array_fill_keys(array_column(ShopCategories::all(), 'slug'), 0);

            if (self::ready()) {
                $by = self::reaching(PublicListings::query(), $reach)->setEagerLoads([])->groupBy('category_id')->selectRaw('category_id, count(*) as total')->pluck('total', 'category_id');

                foreach (ProductCategory::query()->with('parent')->whereKey($by->keys()->all())->get() as $c) {
                    $slug = ShopCategories::slug($c->parent ?? $c);
                    if (isset($counts[$slug])) {
                        $counts[$slug] += (int) $by[$c->getKey()];
                    }
                }
            }

            return $counts;
        });

        if (StorefrontSettings::samples()) {
            foreach (self::samples(null, null, ['reach' => $reach]) as $p) {
                $slug = $p['category'];
                $counts[$slug] = ($counts[$slug] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /** Districts products are sent from, by English name, for the filter. @return array<string, array{bn: string, en: string}> */
    public static function areas(): array
    {
        $areas = StorefrontSettings::samples() ? SampleCatalog::areas() : [];

        foreach (array_unique(array_filter(array_column(self::sending(), 'district'))) as $key) {
            if (($d = Locations::district($key)) !== null) {
                $areas[$d['en']] = ['bn' => $d['bn'], 'en' => $d['en']];
            }
        }
        ksort($areas);

        return $areas;
    }

    /**
     * Upazilas products are sent from, for the filter: of the chosen
     * districts, or of all.
     *
     * @param  list<string>  $areas  English names of districts
     * @return array<string, array<string, string>> district's name => ["bogura:শেরপুর" => name in the page language]
     */
    public static function upazilas(array $areas = []): array
    {
        $places = array_map(fn (array $s) => [$s['district'], $s['upazila']], array_values(self::sending()));

        if (StorefrontSettings::samples()) {
            array_push($places, ...array_map(fn (array $s) => [$s['district'], $s['upazila']['bn'] ?? null], array_values(SampleCatalog::sellers())));
        }

        $out = [];
        foreach ($places as [$key, $name]) {
            $district = Locations::district($key);
            if ($district !== null && Upazilas::valid($key, $name) && ($areas === [] || in_array($district['en'], $areas, true))) {
                $out[SampleCatalog::t($district)][$key.':'.$name] = Upazilas::label($key, $name);
            }
        }
        ksort($out);
        array_walk($out, fn (array &$names) => asort($names));

        return $out;
    }

    /** Kinds of the sellers with something on sale, for the filter. @return list<string> */
    public static function kinds(): array
    {
        return array_values(array_intersect(SellerProfile::KINDS, array_column(self::sending(), 'kind')));
    }

    /** @return list<string> the orders a buyer may choose: "near" when we know where they are, "rating" when something has enough reviews (M20.03) */
    public static function sorts(?string $district = null): array
    {
        return array_values(array_filter(self::SORTS, fn (string $s) => match ($s) {
            'near' => $district !== null,
            'rating' => StorefrontSettings::samples() || RatingSums::any(),
            default => true,
        }));
    }

    // ------------------------------------------------------------ one thing

    /**
     * Whether a buyer of this district can get it: the seller sends it there
     * (its sale area and the seller's own delivery rules), or it can be
     * picked up in the seller's district, which is theirs too. True while
     * the district is not known.
     */
    public static function canReach(array $product, ?string $buyer): bool
    {
        if ($product['kind'] === 'vehicle' || Locations::district($buyer) === null) {
            return true;
        }

        if ($product['live']) {
            return ShopSellers::reaches($product['sending'], $product['scope'], $buyer);
        }

        return $product['scope'] === 'pickup' ? $product['district'] === $buyer
            : Locations::reaches($product['scope'], (string) $product['district'], $buyer);
    }

    /** Sale-area badge, such as "শুধু বগুড়া জেলায়" (M15.13). */
    public static function scopeLabel(array $product): string
    {
        return Locations::district($product['district']) !== null ? SampleCatalog::scopeLabel($product)
            : (string) __(in_array($product['scope'], ['district', 'division'], true) ? 'storefront.scope_near' : 'site.shop.scope_badges.'.$product['scope']);
    }

    /** "৳১,১৫,০০০" or "৳৬৮.৫০" from paisa: the paisa only when there are any. */
    public static function taka(int $paisa): string
    {
        $money = Display::money(Num::format($paisa, 2));

        return $paisa % 100 === 0 ? mb_substr($money, 0, -3) : $money;
    }

    /** A product with nothing of its own to show in English keeps the Bangla text. @return array{bn: string, en: string} */
    private static function both(?string $bn, ?string $en): array
    {
        return ['bn' => (string) $bn, 'en' => (string) (filled($en) ? $en : $bn)];
    }

    /** @param  iterable<OnlineListing>  $listings  with the relations of PublicListings::query() @return list<array<string, mixed>> */
    private static function products(iterable $listings): array
    {
        $sellers = [];
        $sending = null;
        $out = [];

        foreach ($listings as $listing) {
            $id = (string) $listing->business_id;
            $sending ??= self::sending();
            // A page often has many products of one seller.
            $sellers[$id] ??= self::seller(PublicListings::seller($listing->business)) + ['sending' => $sending[$id] ?? ShopSellers::one($id)];
            $out[] = self::product($listing, $sellers[$id]);
        }

        return $out;
    }

    /** @param  array<string, mixed>|null  $seller  self::seller() when it is at hand, with its row of ShopSellers in "sending" */
    public static function product(OnlineListing $listing, ?array $seller = null): array
    {
        $seller ??= self::seller(PublicListings::seller($listing->business));
        $sending = $seller['sending'] ?? ShopSellers::one((string) $listing->business_id);
        $row = self::firstRow($listing);
        $top = $listing->category?->parent ?? $listing->category;
        $photo = $listing->photos->first();
        $prices = $listing->variants->pluck('price_now_paisa')->filter()->unique();
        $paisa = (int) ($row?->price_now_paisa ?? $listing->price_paisa);
        $before = null;
        $offer = null;

        // Batch 18 (M21.02): the offer of this very day, whatever the price kept for the lists still says.
        if ($row?->price_now_paisa !== null && ! $listing->isBig()) {
            $before = (int) ($row->price_before_paisa ?? $row->price_now_paisa);
            [$paisa, $offer] = ListingPrices::today($row, $before);
        }

        $product = [
            'live' => true,
            'id' => (string) $listing->getKey(),
            'slug' => (string) $listing->slug,
            'category' => $top === null ? null : ShopCategories::slug($top),
            'icon' => (string) ($listing->category?->icon ?: $top?->icon ?: '🛍️'),
            'kind' => 'item',
            // A seller who sends nothing sells at the shop only.
            'scope' => $sending['sends'] ? SampleCatalog::narrowest((string) $listing->sale_scope, $sending['widest']) : 'pickup',
            'sending' => $sending,
            'name' => self::both($listing->name, $listing->name_en),
            'description' => self::both($listing->description, null),
            'price_paisa' => $paisa,
            'price_from' => $prices->count() > 1,
            'old_price' => null,
            // The usual price and the offer that lowers it today, both null without one.
            'before_paisa' => $offer === null ? null : $before,
            'offer' => $offer === null ? null : ['name' => (string) $offer->name, 'until' => $offer->ends_on, 'percent' => ShopOffers::percentOff((int) $before, (int) $paisa)],
            'unit' => self::both($row?->unit?->name_bn, $row?->unit?->name_en),
            'variant_id' => $row === null ? null : (string) $row->id,
            'rows' => $listing->variants->count(),
            'min_order' => $row !== null && (float) $row->min_order > 1 ? $row->qtyText($row->min_order) : null,
            'photo' => $photo === null ? null : ListingPhotos::url($listing, $photo),
            'seller_key' => $seller['key'],
            'seller_slug' => $seller['slug'],
            'seller' => $seller['name'],
            'seller_url' => $seller['url'],
            'seller_upazila' => $seller['upazila'],
            'district' => $seller['district'],
            'area' => $seller['area'],
            // M20.03 (batch 17): only when enough people reviewed it.
            'rating' => ($tenths = $listing->ratingSum?->tenths()) === null ? null : $tenths / 10,
            'reviews' => (int) $listing->ratingSum?->reviews,
            'sold' => (int) $listing->sold_count,
        ];

        // Batch 17 (M15.14): a vehicle or machine, with its own facts and nothing for the bag.
        return $listing->isBig() ? BigCard::of($product, $listing) : $product;
    }

    /** The row a card shows: the cheapest that can be bought now. */
    private static function firstRow(OnlineListing $listing): ?OnlineListingVariant
    {
        return $listing->variants->filter(fn ($v) => $v->price_now_paisa !== null)
            ->sortBy([fn ($a, $b) => $b->in_stock <=> $a->in_stock, fn ($a, $b) => $a->price_now_paisa <=> $b->price_now_paisa])->first();
    }

    /** A seller as the pages and the bag need them. @param array<string, mixed> $s PublicListings::seller() */
    public static function seller(array $s): array
    {
        $district = Locations::district($s['district']);

        return [
            'key' => 'b-'.$s['business_id'],
            'slug' => $s['slug'],
            'icon' => '🏪',
            'name' => self::both($s['name'], null),
            'district' => $district === null ? null : $s['district'],
            'area' => $district === null ? self::both('', '') : self::both($district['bn'], $district['en']),
            'upazila' => collect(Upazilas::of($s['district']))->first(fn (array $u) => $u[0] === $s['upazila']) ?? array_filter([$s['upazila']]),
            'since' => $s['since'],
            'url' => $s['slug'] === null ? null : route('shop.store', $s['slug']),
            'logo' => $s['slug'] !== null && $s['logo'] ? route('shop.store_image', [$s['slug'], 'logo']) : null,
        ];
    }

    // -------------------------------------------------------------- samples

    /** One sample product in the common shape. */
    public static function sample(array $p): array
    {
        return array_replace($p, [
            'live' => false, 'id' => null, 'sending' => null, 'category' => self::sampleCategory($p['category']),
            'price_paisa' => $p['price'] * 100, 'before_paisa' => null, 'offer' => null, 'price_from' => false, 'variant_id' => null, 'rows' => 1, 'min_order' => null, 'photo' => null,
            'seller_key' => $p['seller_slug'], 'seller_url' => route('shop.seller', $p['seller_slug']), 'sold' => 0,
        ]);
    }

    public static function sampleSeller(array $s): array
    {
        return array_replace($s, ['key' => $s['slug'], 'url' => route('shop.seller', $s['slug']), 'logo' => null]);
    }

    /** @return list<array<string, mixed>> sample products a filter finds, in its order; none when they are off */
    public static function samples(?string $category = null, ?string $query = null, array $filters = []): array
    {
        if (! StorefrontSettings::samples()) {
            return [];
        }

        // What kind of seller a sample has is not known, so that filter leaves them out; nor the kind and brand of a vehicle, nor the union.
        if (($filters['union'] ?? null) !== null || ($filters['kinds'] ?? []) !== [] || ($filters['big'] ?? []) !== [] || ($filters['offer'] ?? null) !== null) {
            return [];
        }

        $found = SampleCatalog::search(null, null, array_diff_key($filters, ['reach' => 1]));
        $reach = $filters['reach'] ?? null;
        $sellers = SampleCatalog::sellers();
        [$district, $upazila] = self::place($filters['upazila'] ?? null);

        $found = array_values(array_filter(array_map(self::sample(...), $found),
            fn (array $p) => ($category === null || $p['category'] === $category) && (! isset($filters['big']) || $p['kind'] === 'vehicle') && self::canReach($p, $reach)
                && ($upazila === null || ($p['district'] === $district && ($sellers[$p['seller_slug']]['upazila']['bn'] ?? null) === $upazila))
                && ShopWords::inSample($p, $query)));

        if (($filters['sort'] ?? null) === 'near' && ($near = $filters['near'] ?? null) !== null) {
            $far = fn (array $p) => ShopSellers::distance($p['district'], $sellers[$p['seller_slug']]['upazila'] ?? null, $near[0], $near[1]);
            usort($found, fn (array $a, array $b) => $far($a) <=> $far($b));
        }

        return $found;
    }

    /** "bogura:শেরপুর" => its two parts. @return array{0: ?string, 1: ?string} */
    private static function place(?string $key): array
    {
        return $key === null ? [null, null] : array_pad(explode(':', $key, 2), 2, null);
    }

    /** The platform's category a sample belongs to; its own while there is none. */
    private static function sampleCategory(string $slug): string
    {
        return ShopCategories::find($slug)['slug'] ?? $slug;
    }

    // --------------------------------------------------------------- inside

    /** Real products for a filter, not sorted yet; null when there can be none. */
    private static function query(?string $category, ?string $words, array $filters): ?Builder
    {
        if (! self::ready()) {
            return null;
        }

        $query = ShopWords::filter(PublicListings::query(), $words);

        if ($category !== null) {
            $id = ShopCategories::find($category)['id'] ?? null;
            if ($id === null) {
                return null;
            }
            $query->whereIn('online_listings.category_id', ShopCategories::idsOf($id));
        }

        // Batch 17 (M15.14): only vehicles and machines, of the kind, brand, year and state chosen.
        if (($filters['big'] ?? null) !== null) {
            $query = BigFilter::apply($query, $filters['big']);
        }

        // Batch 18 (M21.02): only what is on offer today; a fair's id, or '' for every offer.
        if (($filters['offer'] ?? null) !== null) {
            $query = OfferBook::narrow($query, $filters['offer'] === '' ? null : $filters['offer']);
        }

        if (($filters['min'] ?? null) !== null) {
            $query->where('online_listings.price_paisa', '>=', $filters['min'] * 100);
        }

        if (($filters['max'] ?? null) !== null) {
            $query->where('online_listings.price_paisa', '<=', $filters['max'] * 100);
        }

        if (($filters['areas'] ?? []) !== []) {
            $query->whereIn('online_listings.business_id', ShopSellers::where(fn (array $s) => in_array(Locations::district($s['district'])['en'] ?? null, $filters['areas'], true)));
        }

        if (($filters['upazila'] ?? null) !== null) {
            $query->whereIn('online_listings.business_id', ShopSellers::where(fn (array $s) => [$s['district'], $s['upazila']] === self::place($filters['upazila'])
                && (($filters['union'] ?? null) === null || $s['union'] === $filters['union'])));
        }

        if (($filters['kinds'] ?? []) !== []) {
            $query->whereIn('online_listings.business_id', ShopSellers::where(fn (array $s) => in_array($s['kind'], $filters['kinds'], true)));
        }

        return self::reaching($query, $filters['reach'] ?? null);
    }

    /** Only what a buyer of this district can get, the same answer as canReach(). */
    private static function reaching(Builder $query, ?string $buyer): Builder
    {
        if (Locations::district($buyer) === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($buyer) {
            // Seen and bought at the seller's place, from any district (M15.14).
            $q->where('online_listings.kind', OnlineListing::BIG);

            foreach (ShopSellers::byScope($buyer) as $scope => ['in' => $in, 'out' => $out]) {
                $q->orWhere(fn (Builder $w) => $w->where('online_listings.sale_scope', $scope)
                    // The shorter list of the two: most sellers send everywhere.
                    ->when(count($out) < count($in), fn (Builder $x) => $x->whereNotIn('online_listings.business_id', $out), fn (Builder $x) => $x->whereIn('online_listings.business_id', $in)));
            }
        });
    }

    /** @param  array{0: string, 1: ?string, 2?: ?string}|null  $near  the buyer's district, upazila and union */
    private static function sorted(Builder $query, string $sort, ?array $near = null, ?string $words = null): Builder
    {
        if ($sort === 'near' && $near !== null) {
            $query = self::nearest($query, $near[0], $near[1], $near[2] ?? null);
        }

        return (match ($sort) {
            'price_low' => $query->orderBy('online_listings.price_paisa'),
            'price_high' => $query->orderByRaw('online_listings.price_paisa DESC NULLS LAST'),
            'new' => $query,
            // Best rated first (M20.03), those with too few reviews after them.
            'rating' => $query->orderByRaw('(select case when r.reviews >= ? then r.stars * 1.0 / r.reviews end from rating_sums r where r.online_listing_id = online_listings.id) desc nulls last', [max(1, (int) ReviewSettings::get('shown_from'))])
                ->orderByDesc('online_listings.sold_count'),
            // Found by its own name before found by its category or seller.
            default => ShopWords::bestFirst($query, $words)->orderByDesc('online_listings.sold_count'),
        })->orderByRaw('online_listings.live_at DESC NULLS LAST')->orderBy('online_listings.id');
    }

    /** The buyer's own union first, then the upazila, the district, the division and the rest (M16.02). */
    private static function nearest(Builder $query, string $district, ?string $upazila, ?string $union): Builder
    {
        $when = '';
        $values = [];

        foreach (ShopSellers::byDistance($district, $upazila, $union) as $far => $ids) {
            $when .= ' when online_listings.business_id in ('.implode(', ', array_fill(0, count($ids), '?')).') then '.$far;
            array_push($values, ...$ids);
        }

        return $when === '' ? $query : $query->orderByRaw('case'.$when.' else '.ShopSellers::FAR.' end', $values);
    }

    /** What the lists need of every seller with something on sale. @return array<string, array<string, mixed>> */
    private static function sending(): array
    {
        return self::ready() ? ShopSellers::all() : [];
    }

    private static function kept(string $key, callable $make): array
    {
        return Cache::remember($key, max(1, (int) StorefrontSettings::get('counts_cache_seconds')), $make);
    }

    /** Whether the listings' tables are there; the website also opens on an empty database. */
    private static function ready(): bool
    {
        try {
            return ListingRefresh::ready();
        } catch (Throwable) {
            return false;
        }
    }
}
