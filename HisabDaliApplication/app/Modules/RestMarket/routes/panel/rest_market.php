<?php

// M82.04 The market of the morning and the list for it (/panel/rest_market, names panel.rest_market.*). Loaded by routes/panel.php inside its group. Only while M82 is on. Added by hand (batch 46).

use App\Modules\RestMarket\Controllers\RestMarketController;
use Illuminate\Support\Facades\Route;

Route::prefix('rest_market')->name('rest_market.')->middleware('module:M82')->whereUuid('market')->group(function () {
    Route::middleware('permission:service.restaurant.market.view,service.restaurant.market.record')->group(function () {
        Route::get('/', [RestMarketController::class, 'index'])->name('index');
        Route::get('/report', [RestMarketController::class, 'report'])->name('report');
        Route::get('/list', [RestMarketController::class, 'list'])->name('list');
        Route::get('/{market}', [RestMarketController::class, 'show'])->name('show');
    });

    Route::middleware('permission:service.restaurant.market.record')->group(function () {
        Route::get('/create', [RestMarketController::class, 'create'])->name('create');
        Route::post('/', [RestMarketController::class, 'store'])->name('store');
        Route::post('/list', [RestMarketController::class, 'storeList'])->name('list.store');
        Route::post('/{market}/undo', [RestMarketController::class, 'undo'])->name('undo');
    });
});
