<?php

// M21.02 What is cheaper today. Added by hand (batch 18). Loaded by routes/site.php (Modules::routeFiles('site')).

use App\Modules\ShopOffers\Controllers\OfferPageController;
use Illuminate\Support\Facades\Route;

Route::get('/shop/offers', OfferPageController::class)->name('shop.offers');
