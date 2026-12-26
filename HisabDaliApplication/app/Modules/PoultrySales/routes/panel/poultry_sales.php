<?php

// M57.04 Sales of a poultry farm (/panel/poultry_sales, names panel.poultry_sales.*). Loaded by routes/panel.php inside its group. Added by hand (batch 35).

use App\Modules\PoultrySales\Controllers\PoultrySaleController;
use Illuminate\Support\Facades\Route;

Route::prefix('poultry_sales')->name('poultry_sales.')->middleware('module:M57')->controller(PoultrySaleController::class)->group(function () {
    // Who writes the money or sees the profit sees the list.
    Route::middleware('permission:agri.livestock.money.create,agri.livestock.profit.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{trade}', 'show')->name('show')->whereUuid('trade');
        Route::get('/{trade}/receipt', 'receipt')->name('receipt')->whereUuid('trade');
    });

    Route::middleware('permission:agri.livestock.money.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
    });

    Route::post('/{trade}/undo', 'undo')->name('undo')->whereUuid('trade')->middleware('permission:agri.livestock.money.reverse');
});
