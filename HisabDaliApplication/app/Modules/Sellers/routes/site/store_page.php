<?php

// M15.03 Public store page. Added by hand (batch 10). Loaded by routes/site.php (Modules::routeFiles('site')):
// URL /shop/stores/{slug}, route names shop.store and shop.store_image. The sample sellers of the shop's
// sample catalogue have theirs at /shop/sellers/{slug}, while the samples are on (storefront.sample_products).

use App\Modules\Sellers\Controllers\StorePageController;
use App\Modules\Sellers\Support\SellerSettings;
use Illuminate\Support\Facades\Route;

Route::prefix('shop/stores/{slug}')->name('shop.')->controller(StorePageController::class)
    ->where(['slug' => '[a-z0-9-]+'])->middleware('throttle:'.(int) SellerSettings::get('web_rate_per_minute').',1')
    ->group(function () {
        Route::get('/', 'show')->name('store');
        Route::get('/{image}', 'image')->whereIn('image', ['logo', 'cover'])->name('store_image');
    });
