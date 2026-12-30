<?php

// M82.03 Recipes of a restaurant, by dish (/panel/rest_recipes, panel.rest_recipes.*). Added by hand (batch 46): a recipe is a secret
// of the house, so even the list asks for recipe.view. Loaded by routes/panel.php inside its group. Only while M82 is on.

use App\Modules\RestRecipes\Controllers\RestRecipeController;
use Illuminate\Support\Facades\Route;

Route::prefix('rest_recipes')->name('rest_recipes.')->controller(RestRecipeController::class)->middleware(['module:M82', 'permission:service.restaurant.recipe.view'])->whereUuid('restDish')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{restDish}', 'show')->name('show');

    Route::middleware('permission:service.restaurant.recipe.manage')->group(function () {
        Route::get('/{restDish}/edit', 'edit')->name('edit');
        Route::put('/{restDish}', 'update')->name('update');
        Route::post('/{restDish}/stop', 'stop')->name('stop');
        Route::post('/{restDish}/material', 'material')->name('material')->middleware('permission:core.inventory.item.create');
    });
});
