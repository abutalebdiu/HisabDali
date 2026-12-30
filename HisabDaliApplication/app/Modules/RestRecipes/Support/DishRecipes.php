<?php

namespace App\Modules\RestRecipes\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\RestMenu\Models\RestDish;
use App\Modules\RestMenu\Models\RestDishSize;
use App\Modules\RestMenu\Support\Menu;
use App\Modules\RestMenu\Support\MenuException;
use App\Modules\RestMenu\Support\MenuSettings;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M82.03 A dish has one recipe for all its sizes, kept by the engine of the
 * bakery (BakeRecipes\Support\Recipes, with RestHouse) on the item of its full
 * size, or of the first one while there is no full. Every size takes its share
 * of it. If another size becomes the full one later, the recipe stays where it
 * is and the shares are worked out against that size.
 *
 * What a dish needs and costs is a secret of the house: a page that calls this
 * asks for service.restaurant.recipe.view (report.view for sums).
 *
 * For other modules: ::costs($b, [item ids]) = raw material of one plate of
 * each size at today's average cost, in paisa (null: no recipe, or a material
 * without a cost yet); ::need() what so many plates take out of the stock.
 * Added by hand (batch 46).
 */
final class DishRecipes
{
    /** Things kept in the stock that are not on the menu, with their units. @return Builder<Item> */
    public static function materialQuery(Business $b): Builder
    {
        return Item::query()->withoutGlobalScope('business')->where('items.business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('items.id', DB::table('rest_dish_sizes')->where('business_id', $b->getKey())->select('item_id'))->with(['baseUnit', 'packUnit'])->orderBy('name')->orderBy('items.id');
    }

    /** The size the recipe of a dish hangs on. @param Collection<int, RestDishSize> $sizes all sizes of one dish @param Collection<string, BakeRecipe> $recipes by item id */
    public static function anchor(Collection $sizes, Collection $recipes): ?RestDishSize
    {
        return $sizes->first(fn (RestDishSize $s) => $recipes->has((string) $s->item_id)) ?? $sizes->firstWhere('size', RestDishSize::FULL) ?? $sizes->first();
    }

    /** Sizes, anchor and recipe of these dishes, or of all cooked ones. @param list<string>|null $dishIds @return array<string, array{dish: RestDish, sizes: Collection<int, RestDishSize>, anchor: RestDishSize, recipe: ?BakeRecipe}> by dish id, in the order of the menu */
    public static function dishes(Business $b, ?array $dishIds = null): array
    {
        $sizes = $dishIds === null ? Menu::sizes($b, false)->filter(fn (RestDishSize $s) => $s->dish->isCooked())->values()
            : RestDishSize::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('dish_id', $dishIds)->with(['dish.section', 'item.baseUnit'])->orderBy('sort')->orderBy('created_at')->orderBy('id')->get()->filter(fn (RestDishSize $s) => $s->dish->isCooked())->values();
        $recipes = $sizes->isEmpty() ? collect() : Recipes::currents($b, $sizes->map(fn (RestDishSize $s) => (string) $s->item_id)->all());
        $out = [];

        foreach ($sizes->groupBy(fn (RestDishSize $s) => (string) $s->dish_id) as $id => $of) {
            $anchor = self::anchor($of, $recipes);
            $out[(string) $id] = ['dish' => $anchor->dish, 'sizes' => $of, 'anchor' => $anchor, 'recipe' => $recipes->get((string) $anchor->item_id)];
        }

        return $out;
    }

    /** @return array{dish: RestDish, sizes: Collection<int, RestDishSize>, anchor: RestDishSize, recipe: ?BakeRecipe}|null */
    public static function dish(Business $b, string $dishId): ?array
    {
        return \Illuminate\Support\Str::isUuid($dishId) ? self::dishes($b, [$dishId])[strtolower($dishId)] ?? null : null;
    }

    /**
     * All that so many plates need together, by the recipes in use.
     *
     * @param  array<string, int>  $plates  item id of a size => thousandths of a plate; other items are passed over
     * @return array{materials: array<string, int>, without: list<string>, broken: array<string, int>} materials: item id => millionths of its unit; without: sizes of cooked dishes that have no recipe; broken: sizes whose recipe cannot be read now (a unit is gone) => plates
     */
    public static function need(Business $b, array $plates): array
    {
        $out = ['materials' => [], 'without' => [], 'broken' => []];
        $plates = array_filter($plates, fn (int $q) => $q > 0);
        $dishIds = $plates === [] ? [] : DB::table('rest_dish_sizes as z')->join('rest_dishes as d', 'd.id', '=', 'z.dish_id')->where('z.business_id', $b->getKey())->where('d.kind', RestDish::COOKED)
            ->whereIn('z.item_id', array_map(strval(...), array_keys($plates)))->distinct()->pluck('d.id')->map(strval(...))->all();

        if ($dishIds === []) {
            return $out;
        }

        $dishes = self::dishes($b, $dishIds);
        $factors = Recipes::factors($b, array_filter(array_column($dishes, 'recipe')));

        foreach ($dishes as $d) {
            $mine = $d['sizes']->filter(fn (RestDishSize $s) => isset($plates[(string) $s->item_id]))->mapWithKeys(fn (RestDishSize $s) => [(string) $s->item_id => $plates[(string) $s->item_id]])->all();

            if ($d['recipe'] === null) {
                array_push($out['without'], ...array_map(strval(...), array_keys($mine)));

                continue;
            }

            $of = [];

            try {
                foreach ($d['sizes'] as $s) {
                    if (! isset($mine[(string) $s->item_id])) {
                        continue;
                    }

                    foreach (Recipes::scaled($b, $d['recipe'], self::share($s, $mine[(string) $s->item_id], $d['anchor']), $factors) as $l) {
                        $of[(string) $l['item']->getKey()] = ($of[(string) $l['item']->getKey()] ?? 0) + $l['micro'];
                    }
                }

                foreach ($of as $id => $micro) {
                    $out['materials'][$id] = ($out['materials'][$id] ?? 0) + $micro;
                }
            } catch (BakeException) {
                // Nothing of this dish is guessed; it is said on the page.
                $out['broken'] += $mine;
            }
        }

        return $out;
    }

    /**
     * What one plate of each size needs in money at today's average cost.
     *
     * @param  array{sizes: Collection<int, RestDishSize>, anchor: RestDishSize, recipe: ?BakeRecipe}  $d
     * @param  array<string, array<string, int>>|null  $factors  Recipes::factors() of many, looked up once
     * @return array{broken: bool, unpriced: list<string>, most: int, first: ?Item, lines: list<array{item: Item, qty: int, unit: string, paisa: ?int}>, sizes: array<string, array{cost: ?int, price: int, left: ?int, percent: ?string}>}|null null without a recipe; most = plates of the size the recipe is for, sizes by item id, lines for the whole recipe
     */
    public static function figures(Business $b, array $d, ?array $factors = null): ?array
    {
        if ($d['recipe'] === null) {
            return null;
        }

        try {
            $f = Recipes::figures($b, $d['recipe'], $factors);
            $rows = Recipes::scaled($b, $d['recipe'], Num::parse((string) $d['recipe']->yield_qty, Num::QTY), $factors);
        } catch (BakeException $e) {
            return ['broken' => true, 'unpriced' => [], 'most' => 0, 'first' => null, 'lines' => [], 'sizes' => []];
        }

        $lines = array_map(function (array $l) {
            $rate = $l['item']->stockCost?->avg_unit_cost;

            return ['item' => $l['item'], 'qty' => $l['qty'], 'unit' => $l['unit'], 'paisa' => $rate === null ? null : Num::amount($l['base'], Num::parse((string) $rate, Num::RATE))];
        }, $rows);
        $sizes = [];

        foreach ($d['sizes'] as $s) {
            // The material of the whole recipe, shared by the plates it makes and by how much of a plate this size is.
            $cost = $f['unpriced'] !== [] ? null : Num::mulDiv($f['paisa'], self::share($s, 1000, $d['anchor']), Num::parse((string) $d['recipe']->yield_qty, Num::QTY));
            $price = Menu::price($s);
            $sizes[(string) $s->item_id] = ['cost' => $cost, 'price' => $price, 'left' => $cost === null || $price === 0 ? null : $price - $cost, 'percent' => $cost === null || $price === 0 ? null : Num::format(Num::mulDiv(max(0, $price - $cost), 1000, $price), 1)];
            $cost !== null && $price > 0 && $cost > $price && $sizes[(string) $s->item_id]['percent'] = '-'.Num::format(Num::mulDiv($cost - $price, 1000, $price), 1);
        }

        return ['broken' => false, 'unpriced' => $f['unpriced'], 'most' => intdiv($f['most'], 1000), 'first' => $f['first'], 'lines' => $lines, 'sizes' => $sizes];
    }

    /** Raw material of one plate at today's average cost. @param list<string> $itemIds sizes @return array<string, ?int> paisa by item id */
    public static function costs(Business $b, array $itemIds): array
    {
        $out = array_fill_keys($itemIds, null);
        $ids = DB::table('rest_dish_sizes')->where('business_id', $b->getKey())->whereIn('item_id', $itemIds)->distinct()->pluck('dish_id')->map(strval(...))->all();
        $dishes = $ids === [] ? [] : self::dishes($b, $ids);
        $factors = Recipes::factors($b, array_filter(array_column($dishes, 'recipe')));

        foreach ($dishes as $d) {
            foreach (self::figures($b, $d, $factors)['sizes'] ?? [] as $id => $s) {
                array_key_exists($id, $out) && $out[$id] = $s['cost'];
            }
        }

        return $out;
    }

    /** A raw material that is new: only its name and unit. @throws MenuException raw_taken, raw_unit */
    public static function addMaterial(Business $b, string $name, string $unit): Item
    {
        return DB::transaction(function () use ($b, $name, $unit) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            in_array($unit, (array) MenuSettings::get('raw_units'), true) || throw new MenuException('raw_unit', [], 'raw_unit', 'rest_recipes');
            $have = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->toBase()->pluck('name')->contains(fn ($n) => Item::normalizeName((string) $n) === Item::normalizeName($name));
            $have && throw new MenuException('raw_taken', ['name' => $name], 'raw_name', 'rest_recipes');

            return ItemBook::create(['item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->active()->where('key', 'grocery')->value('id') ?? ProductCategory::query()->active()->value('id'),
                'base_unit_id' => Unit::query()->where('key', $unit)->value('id'), 'track_stock' => true]);
        });
    }

    /** So many plates of a size as plates of the size the recipe is for, in thousandths. */
    private static function share(RestDishSize $size, int $plates, RestDishSize $anchor): int
    {
        return $size->is($anchor) ? $plates : Num::mulDiv($plates, Num::parse((string) $size->share, Num::QTY), Num::parse((string) $anchor->share, Num::QTY));
    }
}
