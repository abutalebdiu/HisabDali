<?php

// M66.02 Small goods: the list with labels, the sheet for many at once, what sells. Written by hand (batch 39). Loaded by
// routes/panel.php inside its group: URL /panel/small_goods.

use App\Modules\SmallGoods\Controllers\SmallGoodController;
use Illuminate\Support\Facades\Route;

Route::prefix('small_goods')->name('small_goods.')->controller(SmallGoodController::class)->middleware(['module:M66'])->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:core.inventory.item.view');
    Route::get('/sold', 'sold')->name('sold')->middleware('permission:core.sales.sale.view');
    Route::post('/labels', 'labels')->name('labels')->middleware(['module:M14', 'permission:commerce.pos.label.print']);

    Route::middleware('permission:core.inventory.item.create')->group(function () {
        Route::get('/sheet', 'sheet')->name('sheet');
        Route::post('/sheet', 'storeSheet')->name('sheet.store');
    });
});
