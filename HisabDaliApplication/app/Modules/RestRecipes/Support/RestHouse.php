<?php

namespace App\Modules\RestRecipes\Support;

use App\Models\Business;
use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\BakeRecipes\Support\RecipeHouse;
use App\Modules\Items\Models\Item;
use App\Modules\RestMenu\Models\RestDish;
use App\Modules\RestMenu\Support\Menu;
use Illuminate\Support\Facades\DB;

/**
 * M82.03 The recipes of a restaurant: for a cooked dish, hung on its full size
 * (or its first), out of anything the stock keeps that is not on the menu
 * itself. Added by hand (batch 46).
 */
final class RestHouse implements RecipeHouse
{
    public function made(Business $b, mixed $itemId): Item
    {
        $size = is_string($itemId) ? Menu::find($b, $itemId) : null;
        $size !== null && $size->dish->isCooked() || throw new BakeException('good', [], 'item_id', 'rest_recipes');
        // Two who write the recipe of one dish at once: one after the other.
        RestDish::query()->withoutGlobalScope('business')->whereKey($size->dish_id)->lockForUpdate()->firstOrFail();

        return $size->item;
    }

    public function materials(Business $b, array $lines, array $rows): void
    {
        $menu = DB::table('rest_dish_sizes')->where('business_id', $b->getKey())->whereIn('item_id', array_keys($lines))->value('item_id');

        if ($menu !== null) {
            $at = collect($rows)->search(fn ($r) => is_array($r) && strtolower((string) ($r['item_id'] ?? '')) === (string) $menu);
            throw new BakeException('on_menu', ['item' => $lines[(string) $menu]['item']->name], $at === false ? 'lines' : 'lines.'.$at.'.item_id', 'rest_recipes');
        }
    }

    /** Sold since this version was written, in any size. */
    public function used(BakeRecipe $recipe): bool
    {
        $dish = DB::table('rest_dish_sizes')->where('item_id', $recipe->item_id)->value('dish_id');

        return DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $recipe->business_id)->where('v.voucher_type', 'sale')
            ->where('v.created_at', '>=', $recipe->updated_at)->whereIn('l.item_id', DB::table('rest_dish_sizes')->where('dish_id', $dish)->select('item_id'))->exists();
    }

    public function audits(): string
    {
        return 'service.restaurant.recipe';
    }
}
