<?php

// M81.13 The buyer asks the provider to come again, and the list of goods. Added by hand (batch 24). Loaded by routes/site.php; the page itself is services.booking.

use App\Modules\ServiceWarranty\Controllers\BuyerGoodsController;
use App\Modules\ServiceWarranty\Controllers\BuyerWarrantyController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('services/bookings/{number}')->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
    Route::controller(BuyerWarrantyController::class)->prefix('warranty')->name('services.warranty.')->group(function () {
        Route::get('/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');
        Route::middleware('throttle:20,1,service-warranty')->group(function () {
            Route::post('/', 'ask')->name('ask');
            Route::post('/{claim}/back', 'takeBack')->name('take_back')->whereUuid('claim');
        });
    });
    Route::controller(BuyerGoodsController::class)->prefix('goods')->name('services.goods.')->group(function () {
        Route::get('/print', 'paper')->name('paper');
        Route::get('/{line}/photo', 'photo')->name('photo')->whereUuid('line');
        Route::middleware('throttle:60,1,service-goods')->group(function () {
            Route::post('/', 'add')->name('add');
            Route::post('/agree', 'agree')->name('agree');
            Route::post('/check', 'check')->name('check');
            Route::post('/complain', 'complain')->name('complain');
            Route::post('/{line}/remove', 'remove')->name('remove')->whereUuid('line');
        });
    });
});
