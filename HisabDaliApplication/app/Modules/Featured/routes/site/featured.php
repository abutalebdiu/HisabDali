<?php

// M21.03 The link of a product in front. Added by hand (batch 18). Loaded by routes/site.php (Modules::routeFiles): URL /shop/ad/{id}.

use App\Modules\Featured\Controllers\FeaturedPressController;
use App\Modules\Featured\Support\FeaturedSettings;
use Illuminate\Support\Facades\Route;

Route::get('shop/ad/{featured}', FeaturedPressController::class)->whereUuid('featured')->name('shop.ad')->middleware('throttle:'.(int) FeaturedSettings::get('press_per_minute').',1,featured');
