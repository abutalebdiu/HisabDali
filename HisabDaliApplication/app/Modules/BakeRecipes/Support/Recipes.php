<?php

namespace App\Modules\BakeRecipes\Support;

use App\Models\Business;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\BakeRecipes\Models\BakeRecipeLine;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.01 The only writer of bake_recipes and bake_recipe_lines: so much of a
 * good out of these materials, in the unit people speak in. A good has one
 * recipe in use; a change after something was made by it makes a new version
 * and the old one stays to be read.
 *
 * A recipe is a secret of the shop: whoever calls this for a page checks
 * commerce.bakery.recipe.view first; no name, quantity or method of a recipe
 * goes into a notice, the audit log or a public page.
 *
 * For other modules: Recipes::need($b, [item id => quantity in thousandths of
 * its unit]) gives all that is needed together. Added by hand (batch 40).
 * Batch 46: a restaurant (M82.03) keeps the recipes of its dishes here too;
 * its own rules are a RecipeHouse, and without one it is the bakery.
 */
final class Recipes
{
    private const WITH = ['lines.item.baseUnit', 'lines.item.packUnit', 'lines.item.stockCost', 'lines.unit', 'item.baseUnit', 'item.stockCost'];

    /** The recipe in use of an item, or null. */
    public static function current(Business $b, string $itemId): ?BakeRecipe
    {
        return self::currents($b, [$itemId])->first();
    }

    /** Recipes in use by item id. @param list<string>|null $itemIds @return Collection<string, BakeRecipe> */
    public static function currents(Business $b, ?array $itemIds = null): Collection
    {
        return BakeRecipe::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', BakeRecipe::USED)->when($itemIds !== null, fn ($q) => $q->whereIn('item_id', $itemIds))->with(self::WITH)->get()->keyBy(fn (BakeRecipe $r) => (string) $r->item_id);
    }

    /** Item ids that have a recipe in use: no secret, for pages of who may not read recipes. @return list<string> */
    public static function have(Business $b): array
    {
        return DB::table('bake_recipes')->where('business_id', $b->getKey())->where('state', BakeRecipe::USED)->pluck('item_id')->map(strval(...))->all();
    }

    /** One of this shop with all it holds, or 404. */
    public static function find(Business $b, string $id): BakeRecipe
    {
        abort_unless(Str::isUuid($id), 404);

        return BakeRecipe::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(self::WITH)->findOrFail($id);
    }

    /** All versions of a good, the newest first. @return Collection<int, BakeRecipe> */
    public static function versions(Business $b, string $itemId): Collection
    {
        return BakeRecipe::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->orderByDesc('version')->get();
    }

    /** What can stand in a recipe: raw materials, things to pack in, and what the shop makes itself (chhana, syrup), but never the good itself. @return Collection<int, BakeGood> */
    public static function materials(Business $b, ?string $exceptItemId = null): Collection
    {
        return BakeBook::raw($b)->concat(BakeBook::made($b))->reject(fn (BakeGood $g) => (string) $g->item_id === $exceptItemId)->values();
    }

    /**
     * Writes the recipe of a good. $data: item_id, yield_qty (typed, in the
     * unit of the item), method, lines: by the number of the row a list of
     * item_id, qty (typed), unit_id.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BakeException good, no_lines, same_item, self, material, unit_needed, unit, too_little
     */
    public static function save(Business $b, array $data, ?string $userId, RecipeHouse $house = new BakeHouse): BakeRecipe
    {
        return DB::transaction(function () use ($b, $data, $userId, $house) {
            $item = $house->made($b, $data['item_id'] ?? null);
            $itemId = (string) $item->getKey();
            $lines = self::resolve($b, (array) ($data['lines'] ?? []), $itemId);
            $lines === [] && throw new BakeException('no_lines', [], 'lines', 'bake_recipes');
            $house->materials($b, $lines, (array) ($data['lines'] ?? []));
            $old = BakeRecipe::query()->withoutGlobalScope('business')->where('item_id', $itemId)->where('state', BakeRecipe::USED)->with('lines')->lockForUpdate()->first();
            $yield = Num::format(Num::parse((string) $data['yield_qty'], Num::QTY), Num::QTY);
            $method = blank($data['method'] ?? null) ? null : trim((string) $data['method']);

            if ($old !== null && self::same($old, $yield, $method, $lines)) {
                return $old;
            }

            // Only the words changed, or nothing was made by it yet: the same version is written over.
            $keep = $old !== null && (self::same($old, $yield, $old->method, $lines) || ! $house->used($old));
            $old !== null && ! $keep && $old->forceFill(['state' => BakeRecipe::OLD])->save();
            $row = $keep ? $old : (new BakeRecipe)->forceFill(['business_id' => $b->getKey(), 'item_id' => $itemId, 'version' => 1 + (int) DB::table('bake_recipes')->where('item_id', $itemId)->max('version'), 'created_by' => $userId]);
            $row->forceFill(['state' => BakeRecipe::USED, 'yield_qty' => $yield, 'method' => $method])->save();
            BakeRecipeLine::query()->withoutGlobalScope('business')->where('recipe_id', $row->getKey())->delete();

            foreach (array_values($lines) as $i => $l) {
                (new BakeRecipeLine)->forceFill(['business_id' => $b->getKey(), 'recipe_id' => $row->getKey(), 'item_id' => $l['item']->getKey(), 'sort' => $i, 'qty' => $l['qty'], 'unit_id' => $l['unit_id']])->save();
            }

            // The name of the good only: what is in it is nobody's business.
            Audit::record($house->audits().'.saved', $row, summary: (string) __('bake_recipes.audit.saved', ['name' => $item->name, 'version' => $row->version], 'bn'), meta: ['version' => $row->version], business: $b);

            return self::find($b, (string) $row->getKey());
        });
    }

    /** Written no more: the good is made without a recipe, the old one stays to be read. */
    public static function stop(BakeRecipe $row, RecipeHouse $house = new BakeHouse): void
    {
        DB::transaction(function () use ($row, $house) {
            $row = BakeRecipe::query()->withoutGlobalScope('business')->with('item')->whereKey($row->getKey())->lockForUpdate()->firstOrFail();

            if ($row->isUsed()) {
                $row->forceFill(['state' => BakeRecipe::OLD])->save();
                Audit::record($house->audits().'.stopped', $row, summary: (string) __('bake_recipes.audit.stopped', ['name' => $row->item->name], 'bn'), business: (string) $row->business_id);
            }
        });
    }

    /** The owner deletes the account: how it is made was his secret, the words go. */
    public static function forget(string $userId): void
    {
        DB::table('bake_recipes')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->select('id'))->update(['method' => null, 'updated_at' => now()]);
    }

    /** Factors of all units of the materials of these recipes, in one look. @param iterable<BakeRecipe> $recipes @return array<string, array<string, int>> item id => unit id => millionths */
    public static function factors(Business $b, iterable $recipes): array
    {
        $items = collect($recipes)->flatMap(fn (BakeRecipe $r) => $r->lines->map(fn (BakeRecipeLine $l) => $l->item))->unique(fn (Item $i) => (string) $i->getKey());

        return array_map(fn (array $u) => array_map(fn (array $o) => $o['factor'], $u['options']), ItemUnits::forMany($items, $b));
    }

    /**
     * The materials for so much of the good, each in the unit of the recipe.
     *
     * @param  int  $make  thousandths of the unit of the good
     * @param  array<string, array<string, int>>|null  $factors  factors() of many recipes, looked up once
     * @return list<array{item: Item, unit_id: string, unit: string, factor: int, qty: int, base: int, micro: int}> qty in thousandths of that unit, base in thousandths of the item's own, micro the same in millionths
     */
    public static function scaled(Business $b, BakeRecipe $recipe, int $make, ?array $factors = null): array
    {
        $factors ??= self::factors($b, [$recipe]);
        $yield = Num::parse((string) $recipe->yield_qty, Num::QTY);
        $out = [];

        foreach ($recipe->lines as $l) {
            // Its unit was taken away since: written again, not guessed.
            $factor = $factors[(string) $l->item_id][(string) $l->unit_id] ?? throw new BakeException('unit_gone', ['item' => $l->item->name], 'form', 'bake_recipes');
            // First to millionths of the item's own unit, then to so much of the good: a pinch does not become nothing.
            $micro = Num::mulDiv(Num::parse((string) $l->qty, Num::QTY), $factor, 1000);
            $base = Num::mulDiv($micro, $make, $yield * 1000);
            $out[] = ['item' => $l->item, 'unit_id' => (string) $l->unit_id, 'unit' => self::unitName($l->unit), 'factor' => $factor, 'qty' => max(1, Num::mulDiv(Num::parse((string) $l->qty, Num::QTY), $make, $yield)), 'base' => max(1, $base), 'micro' => Num::mulDiv($micro, $make, $yield)];
        }

        return $out;
    }

    /**
     * All that is needed for these goods together, by the recipes in use.
     *
     * @param  array<string, int>  $make  item id => thousandths of its unit
     * @return array{materials: array<string, array{item: Item, base: int, have: int}>, without: list<string>} materials by item id; without: item ids that have no recipe
     */
    public static function need(Business $b, array $make): array
    {
        $make = array_filter($make, fn (int $q) => $q > 0);
        $recipes = self::currents($b, array_map(strval(...), array_keys($make)));
        $factors = self::factors($b, $recipes);
        $all = $without = [];

        foreach ($make as $itemId => $qty) {
            $recipe = $recipes[(string) $itemId] ?? null;

            if ($recipe === null) {
                $without[] = (string) $itemId;

                continue;
            }

            foreach (self::scaled($b, $recipe, $qty, $factors) as $l) {
                $id = (string) $l['item']->getKey();
                $all[$id] ??= ['item' => $l['item'], 'base' => 0, 'have' => Num::parse((string) $l['item']->stockQty(), Num::QTY)];
                $all[$id]['base'] += $l['base'];
            }
        }

        return ['materials' => $all, 'without' => $without];
    }

    /**
     * What the materials cost today at the average cost, and how much can be
     * made with what is there.
     *
     * @param  array<string, array<string, int>>|null  $factors
     * @return array{paisa: int, unit_paisa: int, unpriced: list<string>, most: int, first: ?Item} paisa for the whole yield, unit_paisa for one piece or kilo, unpriced: materials without a cost yet, most in thousandths, first: what runs out first
     */
    public static function figures(Business $b, BakeRecipe $recipe, ?array $factors = null): array
    {
        $yield = Num::parse((string) $recipe->yield_qty, Num::QTY);
        $sum = 0;
        $unpriced = [];
        $most = $first = null;

        foreach (self::scaled($b, $recipe, $yield, $factors) as $l) {
            $cost = $l['item']->stockCost;
            $rate = $cost?->avg_unit_cost === null ? null : Num::parse((string) $cost->avg_unit_cost, Num::RATE);
            $rate === null ? $unpriced[] = (string) $l['item']->name : $sum += Num::amount($l['base'], $rate);
            $can = (int) floor(max(0, Num::parse((string) $l['item']->stockQty(), Num::QTY)) * $yield / $l['base']);

            if ($most === null || $can < $most) {
                [$most, $first] = [$can, $l['item']];
            }
        }

        // By the piece only whole ones.
        $most = $recipe->item->baseUnit?->key === 'piece' ? intdiv((int) $most, 1000) * 1000 : (int) $most;

        return ['paisa' => $sum, 'unit_paisa' => Num::mulDiv($sum, 1000, $yield), 'unpriced' => $unpriced, 'most' => $most, 'first' => $first];
    }

    /**
     * Typed rows as lines: item, unit, factor, quantity in the item's own unit.
     * Rows with nothing in them are left out.
     *
     * @param  array<int|string, mixed>  $rows
     * @return array<string, array{item: Item, unit_id: string, factor: int, qty: string, base: int}> by item id
     *
     * @throws BakeException same_item, self, material, unit_needed, unit, too_little
     */
    public static function resolve(Business $b, array $rows, string $madeItemId, string $field = 'lines'): array
    {
        $rows = array_filter($rows, fn ($r) => is_array($r) && filled($r['item_id'] ?? null) && filled($r['qty'] ?? null));
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_filter(array_column($rows, 'item_id'), fn ($v) => is_string($v) && Str::isUuid($v)))->with(['baseUnit', 'packUnit', 'stockCost'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $out = [];
        $no = fn (string $reason, array $values, int|string $i, string $at) => new BakeException($reason, $values, $field.'.'.$i.'.'.$at, 'bake_recipes');

        foreach ($rows as $i => $r) {
            $item = $items[strtolower((string) $r['item_id'])] ?? null;
            $item === null || $item->item_type === 'service' || ! $item->track_stock ? throw $no('material', [], $i, 'item_id') : null;
            $id = (string) $item->getKey();
            $id === $madeItemId && throw $no('self', ['item' => $item->name], $i, 'item_id');
            isset($out[$id]) && throw $no('same_item', ['item' => $item->name], $i, 'item_id');
            // 5 of what: gram or kilo? Only an item with one unit needs no answer.
            $units = ItemUnits::options($item, $b);
            blank($r['unit_id'] ?? null) && count($units) > 1 && throw $no('unit_needed', ['item' => $item->name], $i, 'unit_id');
            $unitId = (string) (($r['unit_id'] ?? null) ?: $item->base_unit_id);
            $factor = $units[$unitId]['factor'] ?? 0;
            $factor > 0 || throw $no('unit', ['item' => $item->name, 'units' => implode(', ', array_map(fn (array $u) => Str::before($u['label'], ' ('), $units))], $i, 'unit_id');
            $milli = Num::parse((string) $r['qty'], Num::QTY);
            $base = Num::toBase($milli, $factor);
            $milli <= 0 || $base <= 0 ? throw $no('too_little', ['item' => $item->name], $i, 'qty') : null;
            $out[$id] = ['item' => $item, 'unit_id' => $unitId, 'factor' => $factor, 'qty' => Num::format($milli, Num::QTY), 'base' => $base];
        }

        return $out;
    }

    /** Units that go with these goods, for a form without javascript: item id => [unit id => name]. @param iterable<BakeGood|Item> $goods @return array<string, array<string, string>> */
    public static function units(Business $b, iterable $goods): array
    {
        return array_map(fn (array $u) => array_map(fn (string $l) => Str::before($l, ' ('), $u['units']), ItemUnits::forMany(collect($goods)->map(fn (BakeGood|Item $g) => $g instanceof Item ? $g : $g->item), $b));
    }

    // ------------------------------------------------------------------ steps

    private static function unitName(?\App\Models\Unit $unit): string
    {
        return (string) (app()->getLocale() === 'en' ? $unit?->name_en : $unit?->name_bn);
    }

    /** @param array<string, array<string, mixed>> $lines */
    private static function same(BakeRecipe $old, string $yield, ?string $method, array $lines): bool
    {
        $is = $old->lines->map(fn (BakeRecipeLine $l) => [(string) $l->item_id, (string) $l->qty, (string) $l->unit_id])->all();

        return (string) $old->yield_qty === $yield && $old->method === $method && $is === array_values(array_map(fn (array $l) => [(string) $l['item']->getKey(), $l['qty'], $l['unit_id']], $lines));
    }
}
