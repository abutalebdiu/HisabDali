<?php

// M21.01 HisabDali's own coupons, which HisabDali pays for. Added by hand (batch 18). Loaded by routes/admin.php inside its group: URL
// /admin/coupons, route names admin.coupons.*. Sellers' coupons are looked at in /admin/promotions.

use App\Modules\Coupons\Controllers\AdminCouponController;
use Illuminate\Support\Facades\Route;

Route::prefix('coupons')->name('coupons.')->controller(AdminCouponController::class)->whereUuid('coupon')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.promotion.view');
    Route::middleware('permission:admin.promotion.spend')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{coupon}/edit', 'edit')->name('edit');
        Route::put('/{coupon}', 'update')->name('update');
        Route::post('/{coupon}/stop', 'stop')->name('stop');
    });
});
