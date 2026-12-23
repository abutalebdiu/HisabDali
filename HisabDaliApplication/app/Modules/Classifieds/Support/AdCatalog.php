<?php

namespace App\Modules\Classifieds\Support;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdField;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Storefront\Support\StorefrontSettings;
use App\Support\Display;
use App\Support\Site\SampleAds;
use App\Support\Site\ShopCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M80.04, M80.05, M80.16 What the public pages of ads show: the ads
 * everybody may see (Ad::scopeShown), with those of vehicles the ones of
 * showrooms (AdVehicles), and, only while the shop's samples are on, the
 * sample ads after them. Every list, search and card asks here.
 *
 * A list holds tiles, drawn by classifieds::partials.tile:
 *
 *     ['from' => 'ad', 'ad' => Ad]                a real one, with WITH loaded
 *     ['from' => 'shop', 'product' => array]      a vehicle of the shop, as ShopCatalog gives it
 *     ['from' => 'sample', 'sample' => array]     as SampleAds gives it
 *
 * Added by hand (batch 20).
 */
final class AdCatalog
{
    public const PER_PAGE = 24;

    /** What a card reads; load it on every list of ads. */
    public const WITH = ['photos', 'business.ownerMark', 'identityMark', 'posterStars', 'brand', 'brandModel', 'category.fields', 'category.conditionSet', 'category.parent.fields', 'category.parent.conditionSet'];

    /** TOP ads that run (paid for the ad, or by the package of its business, M80.12), then the others, and last those that were put at the end (the same ad given again and again). */
    private const RANK = 'case when ads.top_until > ? then 0 when ads.low_until > ? then 2 when ads.package_top_until > ? then 0 else 1 end';

    /**
     * The order of every list of ads: TOP first, those put at the end last,
     * then the newest place in the list (listed_at). By price a TOP ad stands
     * at its price like all others, or the order would be a lie. In "newest
     * first" an ad of a verified person counts as some hours newer (M80.13).
     */
    public static function order(Builder $query, string $sort = 'new'): Builder
    {
        $query = match ($sort) {
            'price_low', 'price_high' => $query->orderByRaw('case when ads.low_until > ? then 1 else 0 end', [now()])->orderByRaw('ads.price_paisa '.($sort === 'price_low' ? 'ASC' : 'DESC').' NULLS LAST'),
            default => $query->orderByRaw(self::RANK, [now(), now(), now()])->orderByRaw(self::place().' DESC'),
        };

        return $query->orderByDesc('ads.listed_at')->orderByDesc('ads.id');
    }

    /** Where an ad stands among the others: when it was listed, for a verified one so many hours later (AdSettings, 0 = no difference). */
    private static function place(): string
    {
        $hours = (int) AdSettings::get('verified_lift_hours');

        return $hours < 1 ? 'ads.listed_at' : '(ads.listed_at + case when '.Ad::verifiedSql()." then interval '".$hours." hours' else interval '0 hours' end)";
    }

    /** One page of tiles. */
    public static function search(AdFilters $filters, ?int $page = null): LengthAwarePaginator
    {
        $page ??= Paginator::resolveCurrentPage();
        $rows = self::rows($filters);
        $count = (clone $rows)->count();
        $samples = self::samples($filters);
        $from = ($page - 1) * self::PER_PAGE;
        $tiles = $from >= $count ? [] : self::tiles(self::sorted($rows, $filters)->offset($from)->limit(self::PER_PAGE)->get());

        if (count($tiles) < self::PER_PAGE) {
            array_push($tiles, ...array_slice($samples, max(0, $from - $count), self::PER_PAGE - count($tiles)));
        }

        return (new LengthAwarePaginator($tiles, $count + count($samples), self::PER_PAGE, $page, ['path' => Paginator::resolveCurrentPath()]))->withQueryString();
    }

    /** How many a filter finds. */
    public static function total(AdFilters $filters): int
    {
        return self::rows($filters)->count() + count(self::samples($filters));
    }

    /** Ads (never the shop's vehicles) for one block of a page. @return Collection<int, Ad> */
    public static function some(int $limit, ?AdFilters $filters = null, bool $onlyTop = false): Collection
    {
        $query = Ad::query()->shown();
        $filters === null || $filters->apply($query);

        return self::order($query->when($onlyTop, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('ads.top_until', '>', now())->orWhere('ads.package_top_until', '>', now()))))->with(self::WITH)->limit($limit)->get();
    }

    /** What stands in each category in this place, the vehicles of showrooms and the samples counted in; a main one holds its sub-categories. @return array<string, int> by key */
    public static function counts(AdFilters $place): array
    {
        $by = $place->onPlace(Ad::query()->shown())->groupBy('ads.ad_category_id')->selectRaw('ads.ad_category_id as id, count(*) as total')->toBase()->pluck('total', 'id');
        $out = [];

        foreach (AdTree::open() as $main) {
            $out[$main->key] = (int) ($by[$main->getKey()] ?? 0);

            foreach ($main->children as $child) {
                $out[$main->key] += $out[$child->key] = (int) ($by[$child->getKey()] ?? 0);
            }
        }

        foreach (AdVehicles::counts($place) as $key => $count) {
            isset($out[$key]) && $out[$key] += $count;
        }

        $samples = array_count_values(array_filter(array_map(fn (array $a) => AdTree::old($a['category']), self::inPlace(SampleAds::ads(), $place))));

        foreach ($samples === [] ? [] : AdCategory::query()->whereIn('key', array_keys($samples))->with('parent')->get() as $category) {
            foreach (array_filter([$category->key, $category->parent?->key]) as $key) {
                isset($out[$key]) && $out[$key] += $samples[$category->key];
            }
        }

        isset($out[AdVehicles::CATEGORY]) && $out[AdVehicles::CATEGORY] += count(AdVehicles::samplesIn($place));

        return $out;
    }

    /** A category that takes no new ads any more, while some of its ads still run. */
    public static function closing(string $key): ?AdCategory
    {
        $category = AdCategory::query()->where('key', $key)->with('parent')->first();

        return $category !== null && Ad::query()->shown()->whereIn('ads.ad_category_id', AdCategory::query()->select('id')->whereKey($category->getKey())->orWhere('parent_id', $category->getKey()))->exists() ? $category : null;
    }

    // ----------------------------------------------------------- one ad

    /** The ad behind an address, while everybody may see it. */
    public static function find(string $slug): ?Ad
    {
        return Ad::query()->shown()->where('ads.slug', $slug)->with([...self::WITH, 'user'])->first();
    }

    /** One that was on show and is sold, ended or over; never one that was refused, held back or whose poster is not to be seen. */
    public static function gone(string $slug): ?Ad
    {
        $ad = Ad::query()->where('slug', $slug)->whereNotNull('live_at')->whereNull('held_at')->whereIn('state', [Ad::LIVE, Ad::SOLD, Ad::CLOSED, Ad::EXPIRED])->with(['category.parent', 'user'])->first();

        if ($ad === null || $ad->isLive() || $ad->category === null || $ad->user?->status !== 'active'
            || AdSanction::query()->running()->where('user_id', $ad->user_id)->whereIn('kind', [AdSanction::HIDDEN, AdSanction::BANNED])->exists()) {
            return null;
        }

        return $ad;
    }

    /** Others like this one: of the same category, else of the main one; the same model, brand and district first. @return Collection<int, Ad> */
    public static function similar(Ad $ad, int $limit = 8): Collection
    {
        $near = fn (Builder $q) => self::order($q->shown()->whereKeyNot($ad->getKey())
            ->when($ad->ad_model_id !== null, fn (Builder $w) => $w->orderByRaw('case when ads.ad_model_id = ? then 0 else 1 end', [$ad->ad_model_id]))
            ->when($ad->ad_brand_id !== null, fn (Builder $w) => $w->orderByRaw('case when ads.ad_brand_id = ? then 0 else 1 end', [$ad->ad_brand_id]))
            ->orderByRaw('case when ads.district = ? then 0 else 1 end', [$ad->district]))->with(self::WITH)->limit($limit);
        $found = $near(Ad::query()->where('ads.ad_category_id', $ad->ad_category_id))->get();
        $main = $ad->category?->parent_id;

        if ($found->count() < $limit && $main !== null) {
            $more = $near(Ad::query()->whereIn('ads.ad_category_id', AdCategory::query()->select('id')->where('parent_id', $main))->where('ads.ad_category_id', '!=', $ad->ad_category_id))->get();
            $found = $found->concat($more->take($limit - $found->count()));
        }

        return $found;
    }

    /** What one person has on show. */
    public static function ofPerson(string $userId): LengthAwarePaginator
    {
        return self::order(Ad::query()->shown()->where('ads.user_id', $userId))->with(self::WITH)->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * Who gives an ad, as everybody may read it: never the number, nor the
     * exact time they were here.
     *
     * @return array{name: string, business: ?string, since: ?string, online: ?string, count: int, url: string, verified: bool}
     */
    public static function seller(Ad $ad): array
    {
        $user = $ad->user;

        return [
            'name' => (string) ($ad->contact_name ?: $user?->name),
            'business' => $ad->business?->name,
            'since' => $user?->created_at === null ? null : Display::digits($user->created_at->copy()->timezone('Asia/Dhaka')->format('Y')),
            'online' => $user === null ? null : self::online($user),
            'count' => Ad::query()->shown()->where('ads.user_id', $ad->user_id)->count(),
            'url' => route('ads.person', $ad->user_id),
            'verified' => $ad->isVerified(),
        ];
    }

    /** today, week or earlier; null when it is not known. */
    public static function online(User $user): ?string
    {
        $last = collect([$user->last_login_at, DB::table('user_devices')->where('user_id', $user->getKey())->max('last_seen_at')])->filter()->map(fn ($at) => Carbon::parse($at))->max();

        return match (true) {
            $last === null => null,
            $last->gte(Carbon::now('Asia/Dhaka')->startOfDay()) => 'today',
            $last->gte(now()->subDays(7)) => 'week',
            default => 'earlier',
        };
    }

    // ------------------------------------------------------------- cards

    /** "২০১৯ · ৮৪,০০০ কিমি · ১৫০ সিসি": up to three facts the admin ticked for lists. From what WITH loaded. */
    public static function line(Ad $ad): string
    {
        $details = (array) $ad->details;
        $fields = collect([$ad->category, $ad->category?->parent])->filter()->flatMap(fn (AdCategory $c) => $c->fields)->filter(fn (AdField $f) => $f->in_list && ($details[$f->key] ?? '') !== '')->sortBy('sort');

        return $fields->take(3)->map(fn (AdField $f) => $f->type === 'yes_no' ? $f->label().': '.$f->show((string) $details[$f->key]) : $f->show((string) $details[$f->key]))->join(' · ');
    }

    /** "আজ", "৩ দিন আগে": days in Dhaka since everybody could see it. */
    public static function age(Ad $ad): string
    {
        $day = fn (Carbon $at) => $at->copy()->timezone('Asia/Dhaka')->startOfDay();

        return SampleAds::age($ad->live_at === null ? 0 : max(0, (int) round($day($ad->live_at)->diffInDays($day(now()), true))));
    }

    /** The picture on a card. */
    public static function photo(Ad $ad, string $size = 'small'): ?string
    {
        $photo = $ad->photos->first();

        return $photo === null ? null : route('ads.photo', [$photo, $size]);
    }

    /** @param iterable<Ad> $ads @return list<array{from: string, ad: Ad}> */
    public static function asTiles(iterable $ads): array
    {
        return collect($ads)->map(fn (Ad $ad) => ['from' => 'ad', 'ad' => $ad])->values()->all();
    }

    // ----------------------------------------------------------- samples

    /** Sample ads a filter finds, as tiles; none when they are off, or when something was chosen that is not known of them. @return list<array<string, mixed>> */
    public static function samples(AdFilters $filters): array
    {
        if (! StorefrontSettings::samples() || $filters->brand !== null || $filters->details !== [] || $filters->upazila !== null || $filters->verified) {
            return [];
        }

        $keys = $filters->category === null ? null : [$filters->category->key, ...AdCategory::query()->where('parent_id', $filters->category->getKey())->pluck('key')->all()];
        $found = array_filter(self::inPlace(SampleAds::search(null, null, ['condition' => $filters->condition, 'min' => $filters->min, 'max' => $filters->max, 'sort' => $filters->sort]), $filters),
            fn (array $a) => ($keys === null || in_array(AdTree::old($a['category']), $keys, true)) && ($filters->by === null || $a['poster_kind'] === $filters->by) && AdWords::inSample($a, $filters->words));

        return [...array_map(fn (array $a) => ['from' => 'sample', 'sample' => $a], array_values($found)), ...array_map(fn (array $p) => ['from' => 'shop', 'product' => $p], AdVehicles::samples($filters))];
    }

    // -------------------------------------------------------------- inside

    /** @param array<array-key, array<string, mixed>> $samples @return array<array-key, array<string, mixed>> */
    private static function inPlace(array $samples, AdFilters $place): array
    {
        return $place->isWholeCountry() ? $samples : array_filter($samples, fn (array $a) => in_array($a['district'], $place->districts(), true));
    }

    /** Ads and the shop's vehicles in one list, by id: rank, price and place in the list say the order. */
    private static function rows(AdFilters $filters): \Illuminate\Database\Query\Builder
    {
        [$best, $typed] = AdWords::best($filters->words);
        $ads = $filters->apply(Ad::query()->shown())->select('ads.id', 'ads.price_paisa')->selectRaw(($filters->sort === 'new' ? self::place() : 'ads.listed_at').' as at')->selectRaw("'ad' as source")
            ->selectRaw(self::RANK.' as rank', [now(), now(), now()])->selectRaw($best.' as best', $typed)->toBase();
        $shop = AdVehicles::query($filters);

        if ($shop !== null) {
            $ads->unionAll($shop->select('online_listings.id', 'online_listings.price_paisa', 'online_listings.live_at as at')->selectRaw("'shop' as source, 1 as rank, 0 as best")->toBase());
        }

        return DB::query()->fromSub($ads, 'found');
    }

    private static function sorted(\Illuminate\Database\Query\Builder $rows, AdFilters $filters): \Illuminate\Database\Query\Builder
    {
        $rows = match ($filters->sort) {
            'price_low', 'price_high' => $rows->orderByRaw('case when rank = 2 then 1 else 0 end')->orderByRaw('price_paisa '.($filters->sort === 'price_low' ? 'ASC' : 'DESC').' NULLS LAST'),
            default => $rows->orderBy('rank')->orderBy('best'),
        };

        return $rows->orderByRaw('at DESC NULLS LAST')->orderByDesc('id');
    }

    /** @param Collection<int, object> $rows @return list<array<string, mixed>> */
    private static function tiles(Collection $rows): array
    {
        $by = $rows->groupBy('source')->map(fn (Collection $r) => $r->pluck('id')->map(strval(...))->all());
        $ads = isset($by['ad']) ? Ad::query()->with(self::WITH)->findMany($by['ad'])->keyBy(fn (Ad $a) => (string) $a->getKey()) : collect();
        $products = isset($by['shop']) ? collect(ShopCatalog::among($by['shop'], count($by['shop'])))->keyBy('id') : collect();

        return $rows->map(fn (object $r) => match (true) {
            $r->source === 'ad' && $ads->has($r->id) => ['from' => 'ad', 'ad' => $ads[$r->id]],
            $r->source === 'shop' && $products->has($r->id) => ['from' => 'shop', 'product' => $products[$r->id]],
            default => null,
        })->filter()->values()->all();
    }
}
