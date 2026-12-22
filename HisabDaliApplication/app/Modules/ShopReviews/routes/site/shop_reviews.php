<?php

// M20.03 Reviews. Added by hand (batch 17). Loaded by routes/site.php (Modules::routeFiles('site')). A visitor without an
// account may review their own order; OrderAccess decides whose it is.

use App\Modules\ShopReviews\Controllers\BuyerReviewController;
use App\Modules\ShopReviews\Controllers\PublicReviewController;
use App\Modules\ShopReviews\Support\ReviewPhotos;
use App\Modules\ShopReviews\Support\ReviewSettings;
use App\Modules\Storefront\Support\StorefrontSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.(int) ReviewSettings::get('send_per_minute').',1,shop-reviews';

Route::controller(BuyerReviewController::class)->group(function () use ($send) {
    Route::prefix('/shop/orders/{number}/{part}')->name('shop.order.')->where(['number' => 'HD-[0-9]{6}-[0-9]{4,8}', 'part' => 'SO-[0-9]{2}-[0-9]{6,10}'])->group(function () use ($send) {
        Route::get('/review', 'show')->name('review');
        Route::post('/review/{line}', 'save')->name('review.save')->whereUuid('line')->middleware($send);
        Route::post('/rate', 'rate')->name('rate')->middleware($send);
    });

    Route::middleware('auth')->group(function () use ($send) {
        Route::get('/account/reviews', 'index')->name('account.reviews');
        Route::post('/account/reviews/reminder', 'reminder')->name('account.reviews.reminder')->middleware($send);
    });
});

Route::prefix('shop')->name('shop.')->controller(PublicReviewController::class)->group(function () {
    Route::get('/reviews', 'rules')->name('reviews.rules');
    Route::get('/products/{slug}/reviews', 'product')->name('product_reviews')->where('slug', '[a-z0-9-]+');
    Route::get('/stores/{slug}/reviews', 'store')->name('store_reviews')->where('slug', '[a-z0-9-]+');
    Route::get('/reviews/{review}/photos/{photo}/{size}', 'photo')->whereUuid(['review', 'photo'])->whereIn('size', array_keys(ReviewPhotos::SIZES))->name('reviews.photo')
        ->middleware('throttle:'.(int) StorefrontSettings::get('picture_rate_per_minute').',1,shop-pictures');
});
