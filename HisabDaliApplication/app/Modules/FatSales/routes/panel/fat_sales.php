<?php

// M59.04 Sales of fattened animals (/panel/fat_sales, names panel.fat_sales.*). {sale} is the key of one form with all its
// animals, {row} one animal of it. Loaded by routes/panel.php inside its group. Added by hand (batch 36).

use App\Modules\FatSales\Controllers\FatSaleController;
use Illuminate\Support\Facades\Route;

Route::prefix('fat_sales')->name('fat_sales.')->middleware('module:M59')->controller(FatSaleController::class)->whereUuid(['sale', 'row'])->group(function () {
    Route::middleware('permission:agri.livestock.money.create,agri.livestock.profit.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{sale}', 'show')->name('show');
        Route::get('/{sale}/receipt', 'receipt')->name('receipt');
    });
    Route::middleware('permission:agri.livestock.money.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/rows/{row}/hand', 'hand')->name('hand');
    });
    Route::post('/{sale}/undo', 'undo')->name('undo')->middleware('permission:agri.livestock.money.reverse');
});
