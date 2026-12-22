<?php

namespace App\Modules\Classifieds\Support;

use App\Models\ProductCategory;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdBrand;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdField;
use App\Modules\Classifieds\Models\AdModel;
use App\Modules\Sellers\Support\WordMatch;
use Illuminate\Support\Collection;

/**
 * M80.01 The two levels of ad categories and what holds for each: a
 * sub-category left empty follows the one above it. Read by the form, the
 * check before sending and the admin's pages. Added by hand (batch 19).
 */
final class AdTree
{
    /** The categories of the website's first sample pages (MarketCategories) => the code here; those pages still link with their own. */
    private const OLD = [
        'electronics' => 'electronics', 'vehicles' => 'vehicles', 'household' => 'home', 'clothing' => 'fashion', 'books' => 'hobby', 'farm-tools' => 'farm',
        'property' => 'property', 'animals' => 'animals', 'business-equipment' => 'business', 'ac' => 'repair', 'appliance' => 'repair', 'mobile-computer' => 'repair',
        'electric' => 'electric_plumbing', 'plumbing' => 'electric_plumbing', 'shifting' => 'moving', 'tuition' => 'tuition',
    ];

    /**
     * Main categories that take new ads, each with its open sub-categories in "children".
     *
     * @return Collection<int, AdCategory>
     */
    public static function open(): Collection
    {
        $all = AdCategory::query()->with(['productCategory', 'conditionSet'])->where('is_active', true)->orderBy('sort')->orderBy('name_bn')->get();
        $under = $all->whereNotNull('parent_id')->groupBy('parent_id');

        return $all->whereNull('parent_id')->filter(fn (AdCategory $c) => self::shopSaysYes($c))->map(function (AdCategory $main) use ($under) {
            $children = $under->get($main->getKey(), collect())->filter(fn (AdCategory $c) => self::shopSaysYes($c))->values();
            $children->each(fn (AdCategory $c) => $c->setRelation('parent', $main));

            return $main->setRelation('children', $children);
        })->values();
    }

    /** One that takes new ads, by its id, its code or the word of the sample pages. */
    public static function pick(mixed $id): ?AdCategory
    {
        if (! is_string($id) || $id === '') {
            return null;
        }

        // A code of today wins over an old word that sounds the same (batch 20: "books").
        $all = self::open()->flatMap(fn (AdCategory $m) => [$m, ...$m->children]);
        $find = fn (?string $word) => $word === null ? null : $all->first(fn (AdCategory $c) => $c->getKey() === $word || $c->key === $word);

        return $find($id) ?? $find(self::OLD[$id] ?? null);
    }

    /** The code that stands now for a word of the first sample pages ("household" is "home"), or null (batch 20). */
    public static function old(string $word): ?string
    {
        return self::OLD[$word] ?? null;
    }

    /** @return array<string, array<string, string>> for the drop-down: the main name => [id => name], the sub-categories first */
    public static function options(): array
    {
        $out = [];

        foreach (self::open() as $main) {
            $name = trim($main->icon.' '.$main->label());
            $out[$name] = $main->children->mapWithKeys(fn (AdCategory $c) => [(string) $c->getKey() => $c->label()])->all()
                + [(string) $main->getKey() => $main->children->isEmpty() ? $main->label() : (string) __('classifieds.other_of', ['name' => $main->label()])];
        }

        return $out;
    }

    public static function kind(AdCategory $c): string
    {
        return (string) ($c->parent?->kind ?? $c->kind);
    }

    public static function group(AdCategory $c): string
    {
        return $c->limit_group ?: ($c->parent?->limit_group ?: (self::kind($c) === 'service' ? 'services' : 'other'));
    }

    public static function minPhotos(AdCategory $c): int
    {
        return min((int) ($c->min_photos ?: ($c->parent?->min_photos ?: 1)), (int) AdSettings::get('max_photos'));
    }

    /** Days an ad stays live once approved: of the category, the one above, or the general rule (M80.10, batch 20). */
    public static function lifeDays(AdCategory $c): int
    {
        return (int) ($c->life_days ?: ($c->parent?->life_days ?: AdSettings::get('life_days')));
    }

    /** May ads of known people go live here by themselves (M80.07, batch 20)? A sub-category follows the one above unless it is ticked itself. */
    public static function autoLive(AdCategory $c): bool
    {
        return (bool) ($c->auto_live || $c->parent?->auto_live);
    }

    /** @return array<string, array{bn: string, en: string}> empty when no condition is asked for */
    public static function conditions(AdCategory $c): array
    {
        $set = $c->conditionSet ?? $c->parent?->conditionSet;

        return OptionLines::parse($set?->choices);
    }

    /** @return list<string> */
    public static function priceTypes(AdCategory $c): array
    {
        $types = array_values(array_intersect(Ad::PRICE_TYPES, (array) $c->price_types ?: (array) $c->parent?->price_types));

        return $types === [] ? ['total'] : $types;
    }

    public static function note(AdCategory $c): ?string
    {
        $part = app()->getLocale() === 'en' ? 'note_en' : 'note_bn';

        return ($c->{$part} ?: $c->parent?->{$part}) ?: null;
    }

    /** What is asked for: the fields of the main category and its own. @return Collection<int, AdField> */
    public static function fields(AdCategory $c, bool $all = false): Collection
    {
        return AdField::query()->whereIn('ad_category_id', self::ids($c))->when(! $all, fn ($q) => $q->where('is_active', true))
            ->orderBy('sort')->orderBy('label_bn')->get();
    }

    /** Brands of the category and the one above, with their models; one already chosen stays in the list. @return Collection<int, AdBrand> */
    public static function brands(AdCategory $c, ?string $brand = null, ?string $model = null): Collection
    {
        return AdBrand::query()->whereIn('ad_category_id', self::ids($c))->where(fn ($q) => $q->where('is_active', true)->when($brand, fn ($w) => $w->orWhere('id', $brand)))
            ->with(['models' => fn ($q) => $q->where(fn ($w) => $w->where('is_active', true)->when($model, fn ($x) => $x->orWhere('id', $model)))->orderBy('name')])
            ->orderBy('name_en')->get();
    }

    /**
     * Categories a title may belong to, the best first: own words, names,
     * brands and models that stand in it. Our own list, nobody is asked.
     *
     * @return list<AdCategory>
     */
    public static function suggest(string $title, int $most = 3): array
    {
        if (trim($title) === '') {
            return [];
        }

        $open = self::open()->flatMap(fn (AdCategory $m) => [$m, ...$m->children])->keyBy(fn (AdCategory $c) => (string) $c->getKey());
        $score = [];
        $add = function (?string $id, float $points) use (&$score, $open) {
            if ($id !== null && $open->has($id)) {
                $score[$id] = ($score[$id] ?? 0) + $points;
            }
        };

        foreach ($open as $id => $category) {
            foreach (array_unique([...WordMatch::split((string) $category->words), WordMatch::clean((string) $category->name_bn), WordMatch::clean((string) $category->name_en)]) as $word) {
                // A longer word says more: "ভাড়া বাসা" before "বাসা".
                if (WordMatch::find($title, [$word]) !== null) {
                    $add((string) $id, 2 + min(mb_strlen($word), 20) / 5 + ($category->parent_id !== null ? 0.5 : 0));
                }
            }
        }

        foreach (AdBrand::query()->where('is_active', true)->get(['id', 'ad_category_id', 'name_en', 'name_bn']) as $brand) {
            if (WordMatch::find($title, [$brand->name_en, $brand->name_bn]) !== null) {
                $add((string) $brand->ad_category_id, 1.5);
                foreach (AdModel::query()->where('ad_brand_id', $brand->getKey())->where('is_active', true)->pluck('name') as $name) {
                    if (WordMatch::find($title, [(string) $name]) !== null) {
                        $add((string) $brand->ad_category_id, 4);

                        break;
                    }
                }
            }
        }

        arsort($score);

        return array_map(fn (string $id) => $open[$id], array_slice(array_map(strval(...), array_keys($score)), 0, $most));
    }

    /** @return list<string> */
    public static function ids(AdCategory $c): array
    {
        return array_values(array_filter([(string) $c->getKey(), $c->parent_id === null ? null : (string) $c->parent_id]));
    }

    /** One list for shop and ads (M04.02): a linked category that is archived there, or no longer ticked for ads, takes none here. */
    private static function shopSaysYes(AdCategory $c): bool
    {
        $shop = $c->productCategory;

        return $shop === null || ($shop->status === ProductCategory::ACTIVE && in_array('ads', (array) $shop->sections, true));
    }
}
