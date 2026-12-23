<?php

// M29.02 Prices around the business: the board, one thing with its trend, the own crop in store, and followed prices.
// Added by hand (batch 25). Loaded by routes/panel.php inside its group. Telling a price is M29.01 (/panel/price_reports).

use App\Modules\PriceBoard\Controllers\BoardController;
use App\Modules\PriceBoard\Controllers\WatchController;
use Illuminate\Support\Facades\Route;

Route::prefix('market_prices')->name('market_prices.')->middleware(['module:M29', 'permission:agri.market.price.view'])->group(function () {
    Route::get('/', [BoardController::class, 'index'])->name('index');
    Route::get('/held', [BoardController::class, 'held'])->name('held');

    Route::middleware('permission:agri.market.watch.manage')->controller(WatchController::class)->group(function () {
        Route::get('/watches', 'index')->name('watches');
        Route::post('/{subject}/watch', 'store')->whereUuid('subject')->name('watch');
        Route::delete('/watches/{watch}', 'destroy')->whereUuid('watch')->name('unwatch');
    });

    Route::get('/{subject}', [BoardController::class, 'show'])->whereUuid('subject')->name('show');
});
