<?php

// M16.04 Saved products. Added by hand (batch 17); the two shop.wishlist routes were in routes/site.php before. Loaded by
// routes/site.php (Modules::routeFiles('site')).

use App\Modules\Wishlists\Controllers\WishlistController;
use App\Modules\Wishlists\Support\WishlistSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.WishlistSettings::get('send_per_minute').',1,wishlist';

Route::controller(WishlistController::class)->group(function () use ($send) {
    Route::get('/shop/wishlist', 'visitor')->name('shop.wishlist');
    Route::post('/shop/wishlist', 'toggle')->name('shop.wishlist.toggle')->middleware($send);

    Route::middleware('auth')->group(function () use ($send) {
        Route::get('/account/wishlist', 'mine')->name('account.wishlist');
        Route::post('/account/wishlist/news', 'news')->name('account.wishlist.news')->middleware($send);
    });
});
