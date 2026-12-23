<?php

// M29.02 Prices for everybody, without an account. Added by hand (batch 25). Loaded by routes/site.php (Modules::routeFiles('site')).

use App\Modules\PriceBoard\Controllers\SitePriceController;
use Illuminate\Support\Facades\Route;

Route::prefix('market_prices')->name('site.')->controller(SitePriceController::class)->middleware('throttle:60,1,price-board')->group(function () {
    Route::get('/', 'index')->name('market_prices');
    Route::get('/{subject}', 'show')->name('market_price')->where('subject', '[a-z0-9_-]+');
});
