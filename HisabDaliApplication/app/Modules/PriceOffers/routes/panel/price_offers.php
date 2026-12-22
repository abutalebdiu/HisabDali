<?php

// M16.05 Price offers of buyers. Added by hand (batch 17). Loaded by routes/panel.php inside its group: URL /panel/price_offers,
// route names panel.price_offers.*; needs M15 on. Which prices can be talked about is set with the right to change listings.

use App\Modules\PriceOffers\Controllers\SellerOfferController;
use Illuminate\Support\Facades\Route;

Route::prefix('price_offers')->name('price_offers.')->middleware('module:M15')->controller(SellerOfferController::class)
    ->where(['offer' => 'OF-[0-9]{2}-[0-9]{6,10}'])->whereUuid('onlineListing')->group(function () {
        Route::middleware('permission:commerce.seller.offer.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{offer}', 'show')->name('show');
        });
        Route::middleware('permission:commerce.seller.offer.update')->group(function () {
            Route::post('/{offer}/answer', 'answer')->name('answer');
            Route::post('/{offer}/take', 'take')->name('take');
            Route::post('/{offer}/refuse', 'refuse')->name('refuse');
            Route::put('/quotes', 'quotes')->name('quotes');
            // The lowest price is only for those who may agree on one.
            Route::get('/listing/{onlineListing}', 'talk')->name('talk')->middleware('permission:commerce.seller.listing.update');
            Route::put('/listing/{onlineListing}', 'saveTalk')->name('talk.save')->middleware('permission:commerce.seller.listing.update');
        });
    });
