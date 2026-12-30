<?php

namespace App\Modules\BakeRecipes\Support;

use App\Models\Business;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Facades\DB;

/** M67.01 The recipes of a bakery: for what it makes, used by its batches. Added by hand (batch 46), as it was in Recipes. */
final class BakeHouse implements RecipeHouse
{
    public function made(Business $b, mixed $itemId): Item
    {
        $good = BakeBook::needMade($b, $itemId);
        BakeGood::query()->withoutGlobalScope('business')->whereKey($good->getKey())->lockForUpdate()->firstOrFail();

        return $good->item;
    }

    public function materials(Business $b, array $lines, array $rows): void {}

    public function used(BakeRecipe $recipe): bool
    {
        return DB::table('bake_batches')->where('recipe_id', $recipe->getKey())->exists();
    }

    public function audits(): string
    {
        return 'commerce.bakery.recipe';
    }
}
