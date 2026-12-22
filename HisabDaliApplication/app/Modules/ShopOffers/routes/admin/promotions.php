<?php

// M21 Offers and coupons of all shops, and their rules. Added by hand (batch 18). Loaded by routes/admin.php inside its group: URL
// /admin/promotions, route names admin.promotions.*. The fairs are in shop_campaigns.php, HisabDali's own coupons in the Coupons module.

use App\Modules\ShopOffers\Controllers\PromotionController;
use Illuminate\Support\Facades\Route;

Route::prefix('promotions')->name('promotions.')->controller(PromotionController::class)->whereUuid(['offer', 'coupon'])->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.promotion.view');
    Route::post('/offers/{offer}/stop', 'stopOffer')->name('offer.stop')->middleware('permission:admin.promotion.update');
    Route::post('/coupons/{coupon}/stop', 'stopCoupon')->name('coupon.stop')->middleware('permission:admin.promotion.update');
    Route::get('/settings', 'settings')->name('settings')->middleware('permission:admin.promotion.view');
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
});
