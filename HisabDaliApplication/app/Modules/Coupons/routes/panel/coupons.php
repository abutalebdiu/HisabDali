<?php

// M21.01 The shop's coupons. Added by hand (batch 18). Loaded by routes/panel.php inside its group: URL /panel/coupons, route names
// panel.coupons.*; needs M15 on.

use App\Modules\Coupons\Controllers\SellerCouponController;
use Illuminate\Support\Facades\Route;

Route::prefix('coupons')->name('coupons.')->middleware('module:M15')->controller(SellerCouponController::class)->whereUuid('coupon')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:commerce.seller.promotion.view');
    Route::middleware('permission:commerce.seller.promotion.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{coupon}/edit', 'edit')->name('edit');
        Route::put('/{coupon}', 'update')->name('update');
        Route::post('/{coupon}/stop', 'stop')->name('stop');
    });
});
