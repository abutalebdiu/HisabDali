<?php

// M29.02 The settings of the price pages (/admin/price_board). Added by hand (batch 25).

use App\Modules\PriceBoard\Controllers\BoardSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('price_board')->name('price_board.')->controller(BoardSettingsController::class)->group(function () {
    Route::get('/', 'edit')->name('settings')->middleware('permission:admin.market_price.view');
    Route::put('/', 'update')->name('settings.save')->middleware('permission:admin.market_price.update');
});
