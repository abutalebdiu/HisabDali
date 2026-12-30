<?php

namespace App\Modules\BakeRecipes\Support;

use App\Models\Business;
use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\Items\Models\Item;

/**
 * M67.01, M82.03 Whose recipes these are: what a bakery and a restaurant do
 * differently, asked by Recipes. The pages and permissions are each house's
 * own. Added by hand (batch 46).
 */
interface RecipeHouse
{
    /** The good a recipe can be written for, its row locked. @throws BakeException good */
    public function made(Business $b, mixed $itemId): Item;

    /** Refuses a material that cannot stand in a recipe of this house. @param array<string, array<string, mixed>> $lines resolved, by item id @param array<int|string, mixed> $rows as typed @throws BakeException */
    public function materials(Business $b, array $lines, array $rows): void;

    /** Was something made by this version already? Then a change makes a new one. */
    public function used(BakeRecipe $recipe): bool;

    /** First part of the audit actions, before .saved and .stopped. */
    public function audits(): string;
}
