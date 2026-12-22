<?php

// M21.02 The shop's offers. Added by hand (batch 18). Loaded by routes/panel.php inside its group: URL /panel/shop_offers, route names
// panel.shop_offers.*; needs M15 on, like all selling online.

use App\Modules\ShopOffers\Controllers\ShopOfferController;
use Illuminate\Support\Facades\Route;

Route::prefix('shop_offers')->name('shop_offers.')->middleware('module:M15')->controller(ShopOfferController::class)->whereUuid('offer')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:commerce.seller.promotion.view');
    Route::middleware('permission:commerce.seller.promotion.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{offer}/edit', 'edit')->name('edit');
        Route::put('/{offer}', 'update')->name('update');
        Route::post('/{offer}/stop', 'stop')->name('stop');
    });
});
