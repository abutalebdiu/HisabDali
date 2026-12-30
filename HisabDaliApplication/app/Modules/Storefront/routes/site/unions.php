<?php

// M16.02 The unions of an upazila for the forms of a shop and an ad. Added by hand (batch 50). Loaded by routes/site.php
// (Modules::routeFiles('site')); route name shop.unions.

use App\Modules\Storefront\Controllers\UnionListController;
use Illuminate\Support\Facades\Route;

Route::get('/shop/unions', UnionListController::class)->middleware('throttle:'.(int) config('hisabdali.locations.api_per_minute').',1,shop-unions')->name('shop.unions');
