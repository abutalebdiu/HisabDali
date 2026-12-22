<?php

// M19.04 Parcels at courier companies, and the seller's own accounts with them. Added by hand (batch 17); needs module M15 on.
// Loaded by routes/panel.php inside its group: URLs /panel/parcels, /panel/seller/couriers and /panel/seller_orders/{order}/parcel,
// route names panel.parcels.* and panel.seller_couriers.*.

use App\Modules\Couriers\Controllers\ParcelController;
use App\Modules\Couriers\Controllers\SellerCourierController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M15')->group(function () {
    Route::controller(ParcelController::class)->name('parcels.')->group(function () {
        Route::middleware('permission:commerce.seller.order.view')->prefix('parcels')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{parcel}', 'show')->name('show')->whereUuid('parcel');
        });

        Route::middleware('permission:commerce.seller.order.update')->group(function () {
            Route::prefix('parcels/{parcel}')->whereUuid('parcel')->group(function () {
                Route::post('/news', 'say')->name('say');
                Route::post('/look', 'look')->name('look')->middleware('throttle:30,1');
                Route::post('/link', 'link')->name('link');
                Route::post('/cancel', 'cancel')->name('cancel');
            });
            Route::prefix('seller_orders/{sellerOrder}/parcel')->whereUuid('sellerOrder')->group(function () {
                Route::post('/book', 'book')->name('book')->middleware('throttle:60,1');
                Route::post('/give', 'give')->name('give');
            });
        });
    });

    Route::prefix('seller/couriers')->name('seller_couriers.')->controller(SellerCourierController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:commerce.seller.delivery.view');
        Route::middleware('permission:commerce.seller.delivery.update')->whereUuid('courier')->group(function () {
            Route::put('/{courier}', 'save')->name('save');
            Route::post('/{courier}/check', 'check')->name('check')->middleware('throttle:10,1');
            Route::delete('/{courier}', 'forget')->name('forget');
        });
    });
});
