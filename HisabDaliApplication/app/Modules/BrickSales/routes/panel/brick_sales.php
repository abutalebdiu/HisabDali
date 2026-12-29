<?php

// M72.04 Selling bricks (/panel/brick_sales, panel.brick_sales.*): an ordinary sale of M12 with a truck beside it, with the common keys of
// sales. The pages open while M12 is off too and say what is missing. Written by hand (batch 43). Loaded by routes/panel.php inside its group.

use App\Modules\BrickSales\Controllers\BrickSaleController;
use Illuminate\Support\Facades\Route;

Route::prefix('brick_sales')->name('brick_sales.')->middleware(['module:M72', 'permission:core.sales.sale.view'])->controller(BrickSaleController::class)->whereUuid('sale')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/report', 'report')->name('report');
    Route::get('/create', 'create')->name('create')->middleware('permission:core.sales.sale.create');
    Route::post('/', 'store')->name('store')->middleware('permission:core.sales.sale.create');
    Route::get('/{sale}', 'show')->name('show');
    Route::get('/{sale}/slip', 'slip')->name('slip');
});
