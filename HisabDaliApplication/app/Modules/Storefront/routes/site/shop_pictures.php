<?php

// M16.01 Pictures of the shop's pages. Added by hand (batch 12). Loaded by routes/site.php (Modules::routeFiles('site')):
// A count of its own (the last word of throttle), so a page full of pictures does not use up the limit of other pages.
// Route names shop.listing_photo (App\Modules\Listings\Support\ListingPhotos::url() points at it) and shop.banner_picture.

use App\Modules\Listings\Support\ListingPhotos;
use App\Modules\Storefront\Controllers\ShopPictureController;
use App\Modules\Storefront\Support\StorefrontSettings;
use Illuminate\Support\Facades\Route;

Route::prefix('shop')->name('shop.')->controller(ShopPictureController::class)
    ->middleware('throttle:'.(int) StorefrontSettings::get('picture_rate_per_minute').',1,shop-pictures')
    ->group(function () {
        Route::get('/products/{slug}/photos/{photo}/{size}', 'listing')->where('slug', '[a-z0-9-]+')->whereUuid('photo')
            ->whereIn('size', array_keys(ListingPhotos::SIZES))->name('listing_photo');
        Route::get('/banners/{banner}/picture', 'banner')->whereUuid('banner')->name('banner_picture');
    });
