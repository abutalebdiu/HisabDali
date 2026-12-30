<?php

namespace App\Support\Site;

use App\Models\ProductCategory;
use App\Modules\Settings\ShopRules;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The shop's categories (M16.01, M15.11, M15.13): the platform list of
 * M04.02 (/admin/categories), those the admin shows in the shop. A category
 * is named in addresses and in the shop rules by its slug, which is its key
 * with hyphens ("fish_meat" → "fish-meat"). While the platform has no
 * categories at all, the sample list stands in, so the website opens on an
 * empty database. Added by hand (batch 12).
 */
final class ShopCategories
{
    /** Categories of the sample catalogue whose name differs here. */
    private const SAMPLE_ALIASES = ['books' => 'stationery'];

    /** Name of the list kept for one page, in the container. */
    private const KEPT = 'shop.categories.read';

    /**
     * The top categories in list order, in the shape of
     * SampleCatalog::categories() plus "id".
     *
     * @return list<array{id: ?string, slug: string, bn: string, en: string, icon: string, scope: string}>
     */
    public static function all(): array
    {
        $rows = self::models()->whereNull('parent_id')->values();

        return $rows->isEmpty()
            ? array_map(fn (array $c) => ['id' => null] + $c, SampleCatalog::categories())
            : $rows->map(self::row(...))->all();
    }

    /** One category by its slug, sub-categories included. */
    public static function find(?string $slug): ?array
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        $models = self::models();

        if ($models->isEmpty()) {
            $sample = SampleCatalog::category($slug);

            return $sample === null ? null : ['id' => null] + $sample;
        }

        $model = $models->first(fn (ProductCategory $c) => self::slug($c) === $slug)
            ?? $models->first(fn (ProductCategory $c) => self::slug($c) === (self::SAMPLE_ALIASES[$slug] ?? null));

        return $model === null ? null : self::row($model);
    }

    /** Ids of a category and the ones under it, for a filter. @return list<string> */
    public static function idsOf(string $categoryId): array
    {
        return [$categoryId, ...self::models()->where('parent_id', $categoryId)->pluck('id')->map(strval(...))->all()];
    }

    /** For a listing's category field: id => "Food › Rice". @return array<string, string> */
    public static function options(): array
    {
        $models = self::models();
        $out = [];

        foreach ($models->whereNull('parent_id') as $top) {
            $out[(string) $top->id] = $top->label();

            foreach ($models->where('parent_id', $top->id) as $child) {
                $out[(string) $child->id] = $top->label().' › '.$child->label();
            }
        }

        return $out;
    }

    /** Whether a category, named by its slug, holds things that never go into the bag (M15.14, batch 17). */
    public static function isBig(?string $slug): bool
    {
        return $slug !== null && (bool) (self::find($slug)['big'] ?? $slug === 'vehicles');
    }

    public static function slug(ProductCategory $category): string
    {
        return strtr((string) $category->key, '_', '-');
    }

    /** The widest area a category may be sold in (M15.13): its own rule, else its parent's, else the whole country. */
    public static function widestScope(?ProductCategory $category): string
    {
        return self::rule((array) ShopRules::get('category_scope'), $category) ?? 'country';
    }

    /** The area a new listing of a category starts with, never wider than the widest (perishables: own district). */
    public static function startScope(?ProductCategory $category): string
    {
        $start = self::rule((array) config('hisabdali.listings.start_scope'), $category) ?? 'country';

        return SampleCatalog::narrowest($start, self::widestScope($category));
    }

    private static function rule(array $rules, ?ProductCategory $category): ?string
    {
        foreach (array_filter([$category, $category?->parent]) as $c) {
            $scope = $rules[self::slug($c)] ?? null;

            if (in_array($scope, ShopRules::SCOPES, true)) {
                return $scope;
            }
        }

        return null;
    }

    /**
     * Read once for a page: the cards of the shop ask for a category for every
     * product (684 times on the front page before). Nothing outlives the page,
     * so a change shows at once: kept() is empty again for the next request
     * and the next job of a queue worker, and forgotten when a category is
     * saved or deleted (ProductCategory::booted).
     *
     * @return Collection<int, ProductCategory> active categories of the shop, in list order
     */
    private static function models(): Collection
    {
        $kept = self::kept();

        if ($kept->models !== null && $kept->request === request()) {
            return $kept->models;
        }

        try {
            $models = ProductCategory::query()->active()->whereJsonContains('sections', 'shop')->get();
        } catch (Throwable) {
            // No database yet: the sample list stands in, and the next question asks again.
            return collect();
        }

        // The one above it is mostly in the list already.
        $byId = $models->keyBy('id');
        $models->each(fn (ProductCategory $c) => $byId->has((string) $c->parent_id) ? $c->setRelation('parent', $byId[$c->parent_id]) : null);
        $kept->request = request();

        return $kept->models = $models;
    }

    /** The list is read anew at the next question. */
    public static function forget(): void
    {
        self::kept()->models = null;
    }

    /** @return object{request: ?object, models: ?Collection} what was read for this page; the container empties it between jobs */
    private static function kept(): object
    {
        app()->scopedIf(self::KEPT, fn () => (object) ['request' => null, 'models' => null]);

        return app(self::KEPT);
    }

    private static function row(ProductCategory $c): array
    {
        return [
            'id' => (string) $c->id,
            'slug' => self::slug($c),
            'bn' => (string) $c->name_bn,
            'en' => (string) $c->name_en,
            'icon' => (string) ($c->icon ?: '🛍️'),
            'scope' => self::widestScope($c),
            // Vehicles and big machines (M15.14, batch 17).
            'big' => $c->is_big || ($c->parent_id !== null && $c->isBigThing()),
        ];
    }
}
