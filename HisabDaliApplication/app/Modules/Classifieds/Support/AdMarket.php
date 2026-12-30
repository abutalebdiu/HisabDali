<?php

namespace App\Modules\Classifieds\Support;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Support\Display;
use Closure;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M80.04 What people ask for a thing like this one: the middle price and the
 * range between the 10th and the 90th of 100, from the ads of the last
 * market_days that an admin let through. The nearest likeness with
 * market_least ads counts: the same model, the same brand, and for goods
 * without one the same category; of homes and land only those of the same
 * district and about the same size, because nothing else can be compared.
 * Asked prices only, never what somebody told us they sold for.
 * Added by hand (batch 20).
 */
final class AdMarket
{
    /**
     * For the pages: null while the admin has the range switched off.
     *
     * @return array{low: int, middle: int, high: int, count: int, by: string}|null in paisa; by = model, brand, place or category
     */
    public static function range(Ad $ad): ?array
    {
        return AdSettings::get('market_on') ? self::of($ad) : null;
    }

    /** The same for the admin's checks, whether it is shown to people or not. @return array{low: int, middle: int, high: int, count: int, by: string}|null */
    public static function of(Ad $ad): ?array
    {
        $category = $ad->category;

        if ($category === null) {
            return null;
        }

        foreach (self::likes($ad) as [$by, $only]) {
            $query = self::ads($ad)->tap($only);
            $row = $query->selectRaw('count(*) as total, percentile_cont(array[0.1, 0.5, 0.9]) within group (order by ads.price_paisa) as parts')->toBase()->first();

            if ((int) $row->total >= (int) AdSettings::get('market_least')) {
                // "{1500000,1800000.5,2400000}", to the whole taka.
                [$low, $middle, $high] = array_map(fn (string $n) => (int) round((float) $n / 100) * 100, explode(',', trim((string) $row->parts, '{}')));

                return ['low' => $low, 'middle' => $middle, 'high' => $high, 'count' => (int) $row->total, 'by' => $by];
            }
        }

        return null;
    }

    /** "৳১৫,০০০ – ৳২৪,০০০" needs no decimals. */
    public static function taka(int $paisa): string
    {
        return (string) preg_replace('/\.[0০]{2}$/u', '', Display::money(intdiv($paisa, 100)));
    }

    // -------------------------------------------------------------- inside

    /** Other ads of the same category and price kind that everybody saw, or sees, in the last days. */
    private static function ads(Ad $ad): Builder
    {
        return Ad::query()->where('ads.ad_category_id', $ad->ad_category_id)->where('ads.price_type', $ad->price_type)->whereNotNull('ads.price_paisa')
            ->whereIn('ads.state', [Ad::LIVE, Ad::SOLD, Ad::EXPIRED])->where('ads.live_at', '>', now()->subDays((int) AdSettings::get('market_days')))->whereNull('ads.held_at')
            ->when($ad->exists, fn (Builder $q) => $q->whereKeyNot($ad->getKey()))
            ->whereNotExists(fn ($q) => $q->select(DB::raw('1'))->from('ad_sanctions')->whereColumn('ad_sanctions.user_id', 'ads.user_id')->whereIn('ad_sanctions.kind', [AdSanction::HIDDEN, AdSanction::BANNED])
                ->whereNull('ad_sanctions.lifted_at')->where(fn ($w) => $w->whereNull('ad_sanctions.until_at')->orWhere('ad_sanctions.until_at', '>', now())));
    }

    /** From the nearest likeness to the widest; the same condition first, because a new and a used thing cost different. @return list<array{0: string, 1: Closure}> */
    private static function likes(Ad $ad): array
    {
        $same = fn (Builder $q) => $ad->condition === null ? $q->whereNull('ads.condition') : $q->where('ads.condition', $ad->condition);
        $out = [];
        $add = function (string $by, Closure $only) use (&$out, $same, $ad) {
            $out[] = [$by, fn (Builder $q) => $only($same($q))];
            $ad->condition === null || $out[] = [$by, $only];
        };

        if (AdTree::group($ad->category) === 'property') {
            return self::homes($ad);
        }

        if (($model = self::named($ad, 'ad_model_id', 'model_name')) !== null) {
            $brand = self::named($ad, 'ad_brand_id', 'brand_name');
            $add('model', fn (Builder $q) => $model($brand === null ? $q : $brand($q)));
        }

        if (($brand = self::named($ad, 'ad_brand_id', 'brand_name')) !== null) {
            $add('brand', $brand);
        } elseif ($ad->category->parent_id !== null || ! $ad->category->children()->exists()) {
            // "Something else of electronics" is no kind of thing at all.
            $add('category', fn (Builder $q) => $q);
        }

        return $out;
    }

    /** @return list<array{0: string, 1: Closure}> */
    private static function homes(Ad $ad): array
    {
        $details = (array) $ad->details;
        $place = fn (Builder $q) => $q->where('ads.district', $ad->district);
        $about = fn (string $key) => fn (Builder $q) => $place($q)->whereRaw("ads.details->>? ~ '^[0-9]+(\\.[0-9]+)?$'", [$key])
            ->whereRaw("(case when ads.details->>? ~ '^[0-9]+(\\.[0-9]+)?$' then (ads.details->>?)::numeric end) between ? and ?", [$key, $key, (float) $details[$key] * 0.75, (float) $details[$key] * 1.25]);
        $number = fn (string $key) => is_numeric($details[$key] ?? null) && (float) $details[$key] > 0;

        return match (true) {
            $ad->district === null => [],
            $number('size_sqft') => [['place', $about('size_sqft')]],
            $number('land_size') && isset($details['land_unit']) => [['place', fn (Builder $q) => $about('land_size')($q)->where('ads.details->land_unit', $details['land_unit'])]],
            $number('beds') => [['place', fn (Builder $q) => $place($q)->where('ads.details->beds', (string) $details['beds'])]],
            // A room or a seat: the same for whom, in the same upazila.
            isset($details['for_whom']) && $ad->upazila !== null => [['place', fn (Builder $q) => $place($q)->whereIn('ads.upazila', Upazilas::spellings($ad->district, $ad->upazila))->where('ads.details->for_whom', $details['for_whom'])]],
            default => [],
        };
    }

    /** The same one of the list, or the same name when the poster wrote it. */
    private static function named(Ad $ad, string $id, string $name): ?Closure
    {
        return match (true) {
            $ad->{$id} !== null => fn (Builder $q) => $q->where('ads.'.$id, $ad->{$id}),
            trim((string) $ad->{$name}) !== '' => fn (Builder $q) => $q->whereRaw('lower(ads.'.$name.') = ?', [mb_strtolower(trim((string) $ad->{$name}))]),
            default => null,
        };
    }
}
