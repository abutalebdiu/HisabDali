<?php

// M82.03 Raw material by recipe that could not leave the stock yet (/panel/dish_uses, panel.dish_uses.*). Added by hand (batch 46).
// Loaded by routes/panel.php inside its group. Only while M82 is on.

use App\Modules\DishUses\Controllers\DishUseController;
use Illuminate\Support\Facades\Route;

Route::prefix('dish_uses')->name('dish_uses.')->controller(DishUseController::class)->middleware(['module:M82', 'permission:service.restaurant.recipe.view'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::middleware('permission:service.restaurant.recipe.manage,service.restaurant.market.record')->group(function () {
        Route::post('/cut', 'cut')->name('cut');
        Route::post('/leave', 'leave')->name('leave');
    });
    Route::post('/setting', 'setting')->name('setting')->middleware('permission:service.restaurant.recipe.manage');
});
