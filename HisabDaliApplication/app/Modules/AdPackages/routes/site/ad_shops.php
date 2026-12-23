<?php

// M80.12 The page of a shop among the ads. Added by hand (batch 22). Loaded by routes/site.php (Modules::routeFiles('site')): URL /ads/shop/{slug}.

use App\Modules\AdPackages\Controllers\ShopAdsController;
use Illuminate\Support\Facades\Route;

Route::get('/ads/shop/{slug}', [ShopAdsController::class, 'show'])->name('ads.shop')->where('slug', '[a-z0-9-]{2,70}');
