<?php

// M21.01 A code in the bag. Added by hand (batch 18). Loaded by routes/site.php (Modules::routeFiles('site')). Few tries in a minute,
// so that nobody guesses codes.

use App\Modules\Coupons\Controllers\BagCouponController;
use App\Modules\ShopOffers\Support\PromotionSettings;
use Illuminate\Support\Facades\Route;

Route::prefix('shop/coupon')->name('shop.coupon.')->controller(BagCouponController::class)->group(function () {
    Route::post('/', 'add')->name('add')->middleware('throttle:'.(int) PromotionSettings::get('tries_per_minute').',1,shop-coupon');
    Route::post('/remove', 'remove')->name('remove')->middleware('throttle:60,1,shop-coupon-remove');
});
