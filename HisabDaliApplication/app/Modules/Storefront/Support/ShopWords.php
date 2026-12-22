<?php

namespace App\Modules\Storefront\Support;

use App\Models\ProductCategory;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\Sellers\Support\WordMatch;
use App\Support\Site\SampleCatalog;
use App\Support\Site\ShopCategories;
use Illuminate\Database\Eloquent\Builder;

/**
 * M16.02 The words of a search. Every word must be found, in any order, in
 * the product's Bangla or English name, its category (or the one above it)
 * or its seller's name: "রহিমের চাল" finds the rice of রহিমের খামার. Capital
 * letters and Bangla or English digits make no difference.
 *
 * Categories and sellers are few, so they are matched here and the database
 * looks only at the products' names. Added by hand (batch 13).
 */
final class ShopWords
{
    /** The name as WordMatch::clean() writes a word: small letters, English digits, no invisible joiners (translate drops those without a partner). */
    private const NAME = "translate(lower(online_listings.%s), '০১২৩৪৫৬৭৮৯\u{200C}\u{200D}', '0123456789')";

    /** @return list<string> the words typed, cleaned, once each */
    public static function split(?string $typed): array
    {
        $words = preg_split('/[\s,;]+/u', WordMatch::clean((string) $typed), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, max(1, (int) StorefrontSettings::get('search_words')));
    }

    /** Only the listings that have every word. */
    public static function filter(Builder $query, ?string $typed): Builder
    {
        $words = self::split($typed);
        $categories = $words === [] ? [] : self::categories();

        foreach ($words as $word) {
            $has = fn (string $text) => str_contains($text, $word);
            $inCategories = array_keys(array_filter($categories, $has));
            $sellers = ShopSellers::where(fn (array $s) => $has(WordMatch::clean(implode(' ', $s['names']))));

            $query->where(fn (Builder $q) => self::name($q, $word)
                // Batch 17 (M15.14): the kind, brand and model of a vehicle or machine.
                ->orWhereIn('online_listings.id', BigListing::query()->select('online_listing_id')->where('search_words', 'like', self::like($word)))
                ->when($inCategories !== [], fn (Builder $w) => $w->orWhereIn('online_listings.category_id', $inCategories))
                ->when($sellers !== [], fn (Builder $w) => $w->orWhereIn('online_listings.business_id', $sellers)));
        }

        return $query;
    }

    /** Listings with every word in their own name come before those found by category or seller. */
    public static function bestFirst(Builder $query, ?string $typed): Builder
    {
        $tests = [];
        $values = [];

        foreach (self::split($typed) as $word) {
            $tests[] = '('.sprintf(self::NAME, 'name').' like ? or '.sprintf(self::NAME, 'name_en').' like ?)';
            array_push($values, self::like($word), self::like($word));
        }

        return $tests === [] ? $query : $query->orderByRaw('case when '.implode(' and ', $tests).' then 0 else 1 end', $values);
    }

    /** Whether a sample product has every word. */
    public static function inSample(array $product, ?string $typed): bool
    {
        $category = ShopCategories::find($product['category']) ?? SampleCatalog::category($product['category']);
        $text = WordMatch::clean(implode(' ', [...array_values($product['name']), ...array_values($product['seller']), $category['bn'] ?? '', $category['en'] ?? '']));

        foreach (self::split($typed) as $word) {
            if (! str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }

    private static function name(Builder $query, string $word): Builder
    {
        return $query->whereRaw(sprintf(self::NAME, 'name').' like ?', [self::like($word)])
            ->orWhereRaw(sprintf(self::NAME, 'name_en').' like ?', [self::like($word)]);
    }

    /** A typed % or _ stands for itself. */
    private static function like(string $word): string
    {
        return '%'.addcslashes($word, '%_\\').'%';
    }

    /** @return array<string, string> category id => its names and those of the one above it */
    private static function categories(): array
    {
        $all = ProductCategory::query()->active()->get(['id', 'parent_id', 'name_bn', 'name_en'])->keyBy(fn ($c) => (string) $c->id);
        $names = fn (?ProductCategory $c) => $c === null ? '' : $c->name_bn.' '.$c->name_en;

        return $all->map(fn (ProductCategory $c) => WordMatch::clean($names($c).' '.$names($all->get((string) $c->parent_id))))->all();
    }
}
