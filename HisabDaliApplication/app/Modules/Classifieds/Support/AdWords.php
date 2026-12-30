<?php

namespace App\Modules\Classifieds\Support;

use App\Models\Union;
use App\Modules\Classifieds\Models\AdBrand;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Sellers\Support\WordMatch;
use App\Modules\Storefront\Support\ShopWords;
use App\Support\Site\Locations;
use App\Support\Site\MarketCategories;
use App\Support\Site\PlaceNames;
use Illuminate\Database\Eloquent\Builder;

/**
 * M80.04 The words of a search among ads, as ShopWords does it for the shop:
 * every word must be found, in any order, in the title, the category (its
 * names, the one above it, or a word the admin gave it), the brand in either
 * language, the model, or the place. Capital letters and Bangla or English
 * digits make no difference. Categories, brands and places are few, so they
 * are matched here; the database looks at the titles. Never in the
 * description or the poster's name. Added by hand (batch 20).
 */
final class AdWords
{
    /** A column as WordMatch::clean() writes a word: small letters, English digits, no invisible joiners. */
    private const TEXT = "translate(lower(ads.%s), '০১২৩৪৫৬৭৮৯\u{200C}\u{200D}', '0123456789')";

    public static function filter(Builder $query, ?string $typed): Builder
    {
        $words = ShopWords::split($typed);

        if ($words === []) {
            return $query;
        }

        $known = self::known();
        $brands = AdBrand::query()->get(['id', 'name_bn', 'name_en'])->mapWithKeys(fn (AdBrand $b) => [(string) $b->getKey() => WordMatch::clean($b->name_bn.' '.$b->name_en)])->all();

        foreach ($words as $word) {
            $in = self::categoriesOf($word, $known);
            $made = array_keys(array_filter($brands, fn (string $names) => str_contains($names, $word)));
            [$districts, $upazilas, $unions] = self::places($word);

            $query->where(function (Builder $q) use ($word, $in, $made, $districts, $upazilas, $unions) {
                foreach (['title', 'brand_name', 'model_name', 'area', 'union_name'] as $column) {
                    $q->orWhereRaw(sprintf(self::TEXT, $column).' like ?', [self::like($word)]);
                }

                $q->orWhereExists(fn ($m) => $m->selectRaw('1')->from('ad_models')->whereColumn('ad_models.id', 'ads.ad_model_id')->whereRaw('lower(ad_models.name) like ?', [self::like($word)]))
                    ->when($in !== [], fn (Builder $w) => $w->orWhereIn('ads.ad_category_id', $in))
                    ->when($made !== [], fn (Builder $w) => $w->orWhereIn('ads.ad_brand_id', $made))
                    ->when($districts !== [], fn (Builder $w) => $w->orWhereIn('ads.district', $districts))
                    ->when($upazilas !== [], fn (Builder $w) => $w->orWhereIn('ads.upazila', $upazilas))
                    ->when($unions !== [], fn (Builder $w) => $w->orWhereIn('ads.union_name', $unions));
            });
        }

        return $query;
    }

    /** 0 when every word stands in the title itself, else 1: those come first. @return array{0: string, 1: list<string>} an expression and what it binds */
    public static function best(?string $typed): array
    {
        $words = ShopWords::split($typed);

        return $words === [] ? ['0', []] : [
            'case when '.implode(' and ', array_fill(0, count($words), sprintf(self::TEXT, 'title').' like ?')).' then 0 else 1 end', array_map(self::like(...), $words),
        ];
    }

    /** Whether a sample ad (SampleAds) has every word. @param array<string, mixed> $ad */
    public static function inSample(array $ad, ?string $typed): bool
    {
        $category = MarketCategories::find($ad['category']);
        $text = WordMatch::clean(implode(' ', [...array_values($ad['title']), $category['bn'] ?? '', $category['en'] ?? '', ...array_values($ad['area']), ...array_values($ad['district_name'])]));

        return array_filter(ShopWords::split($typed), fn (string $word) => ! str_contains($text, $word)) === [];
    }

    /** Categories one cleaned word names, and all that stand under those; whole words, so "বাস" is not "বাসা". @param array<string, array{names: string, words: list<string>}> $known known() @return list<string> ids */
    public static function categoriesOf(string $word, array $known): array
    {
        return array_keys(array_filter($known, fn (array $c) => in_array($word, $c['words'], true) || WordMatch::find($c['names'], [$word]) !== null));
    }

    /** What every category is called, the names and words of the one above included; read once for all words of a search. @return array<string, array{names: string, words: list<string>}> by category id */
    public static function known(): array
    {
        $all = AdCategory::query()->get(['id', 'parent_id', 'name_bn', 'name_en', 'words'])->keyBy(fn (AdCategory $c) => (string) $c->getKey());

        return $all->map(function (AdCategory $c) use ($all) {
            $above = $c->parent_id === null ? null : $all->get((string) $c->parent_id);

            return [
                'names' => WordMatch::clean($c->name_bn.' '.$c->name_en.' '.$above?->name_bn.' '.$above?->name_en),
                'words' => [...WordMatch::split((string) $c->words), ...WordMatch::split((string) $above?->words)],
            ];
        })->all();
    }

    /** Districts by key, and upazilas and unions by their Bangla name as ads keep them, that begin with this word. @return array{0: list<string>, 1: list<string>, 2: list<string>} */
    public static function places(string $word): array
    {
        $is = fn (string ...$names) => array_filter($names, fn (string $n) => str_starts_with(WordMatch::clean($n), $word)) !== [];

        // A few letters would be half the country.
        return mb_strlen($word) < 4 ? [[], [], []] : [
            array_keys(array_filter(Locations::districts(), fn (array $d) => $is($d['bn'], $d['en']))),
            self::upazilas($is),
            self::unions($word),
        ];
    }

    /** With their former names (batch 50): an ad may still hold one. @param callable(string ...$names): bool $is @return list<string> */
    private static function upazilas(callable $is): array
    {
        $out = [];

        foreach (PlaceNames::districts() as $list) {
            foreach ($list['rows'] as [$bn, $en]) {
                $names = PlaceNames::spellings($list, $bn);
                $is($en, ...$names) && array_push($out, ...$names);
            }
        }

        return array_values(array_unique($out));
    }

    /** Unions are some thousands, so the database looks. @return list<string> */
    private static function unions(string $word): array
    {
        $like = fn (string $w) => addcslashes($w, '%_\\').'%';

        return Union::query()->toBase()->where(fn ($q) => $q->where('name_key', 'like', $like(Union::nameKey($word)))->orWhereRaw('lower(name_en) like ?', [$like($word)]))
            ->distinct()->get(['name_bn', 'former_names'])->flatMap(fn ($u) => [(string) $u->name_bn, ...(array) json_decode((string) $u->former_names, true)])->unique()->values()->all();
    }

    // -------------------------------------------------------------- inside

    /** A typed % or _ stands for itself. */
    private static function like(string $word): string
    {
        return '%'.addcslashes($word, '%_\\').'%';
    }
}
