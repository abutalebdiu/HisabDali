<?php

// M16.05 Bargaining and bulk quotes for buyers. Added by hand (batch 17). Loaded by routes/site.php (Modules::routeFiles('site')).
// A buyer signs in first. Offers: /account/offers, account.offers.*; asking: /shop/products/{slug}/offer and /shop/quote, shop.*.

use App\Modules\PriceOffers\Controllers\BuyerOfferController;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.(int) PriceOfferSettings::get('send_per_minute').',1,price_offers';

Route::middleware('auth')->controller(BuyerOfferController::class)->group(function () use ($send) {
    Route::get('/shop/products/{slug}/offer', 'create')->name('shop.offer.create')->where('slug', '[a-z0-9-]+');
    Route::post('/shop/products/{slug}/offer', 'store')->name('shop.offer.store')->where('slug', '[a-z0-9-]+')->middleware($send);
    Route::get('/shop/quote', 'quote')->name('shop.quote');
    Route::post('/shop/quote', 'quoteStore')->name('shop.quote.store')->middleware($send);

    Route::prefix('account/offers')->name('account.offers.')->where(['offer' => 'OF-[0-9]{2}-[0-9]{6,10}'])->group(function () use ($send) {
        Route::get('/', 'index')->name('index');
        Route::get('/{offer}', 'show')->name('show');
        Route::middleware($send)->group(function () {
            Route::post('/{offer}/accept', 'accept')->name('accept');
            Route::post('/{offer}/counter', 'counter')->name('counter');
            Route::post('/{offer}/withdraw', 'withdraw')->name('withdraw');
            Route::post('/{offer}/buy', 'buy')->name('buy');
        });
    });
});
