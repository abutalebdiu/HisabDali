<?php

// M85.04 Harvest and sale of fish. Loaded by routes/panel.php inside its group. Added by hand (batch 47).

use App\Modules\FishSales\Controllers\FishSaleController;
use App\Modules\FishSales\Controllers\SaleSlipController;
use Illuminate\Support\Facades\Route;

Route::prefix('fish_sales')->name('fish_sales.')->middleware('module:M85')->group(function () {
    Route::controller(FishSaleController::class)->group(function () {
        // Who writes the money or sees the profit sees the list.
        Route::middleware('permission:agri.livestock.money.create,agri.livestock.profit.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{sale}', 'show')->name('show')->whereUuid('sale');
            Route::get('/{sale}/receipt', 'receipt')->name('receipt')->whereUuid('sale');
        });

        Route::get('/report', 'report')->name('report')->middleware('permission:agri.livestock.profit.view');

        Route::middleware('permission:agri.livestock.money.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/{sale}/costs', 'cost')->name('cost')->whereUuid('sale');
        });

        Route::post('/{sale}/undo', 'undo')->name('undo')->whereUuid('sale')->middleware('permission:agri.livestock.money.reverse');
    });

    Route::controller(SaleSlipController::class)->prefix('/{sale}/slips')->name('slips.')->whereUuid(['sale', 'slip'])->group(function () {
        Route::middleware('permission:agri.livestock.money.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
        });

        Route::post('/{slip}/undo', 'undo')->name('undo')->middleware('permission:agri.livestock.money.reverse');
    });
});
