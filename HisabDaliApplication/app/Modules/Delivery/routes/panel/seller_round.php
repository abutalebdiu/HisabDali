<?php

// M19.02, M19.03 Today's own deliveries, a try that failed, goods kept longer. Added by hand (batch 14); needs module M15
// on (module:M15). Loaded by routes/panel.php (Modules::routeFiles) inside its group: route names panel.seller_round.*.

use App\Modules\Delivery\Controllers\SellerRoundController;
use Illuminate\Support\Facades\Route;

Route::controller(SellerRoundController::class)->name('seller_round.')->middleware('module:M15')->whereUuid('sellerOrder')->group(function () {
    Route::get('/seller/round', 'index')->name('index')->middleware('permission:commerce.seller.order.view');
    Route::put('/seller/round/sms', 'sms')->name('sms')->middleware('permission:commerce.seller.delivery.update');

    Route::middleware('permission:commerce.seller.order.update')->group(function () {
        Route::post('/seller_orders/{sellerOrder}/not-given', 'notGiven')->name('not_given');
        Route::post('/seller_orders/{sellerOrder}/keep-longer', 'keepLonger')->name('keep_longer');
    });
});
