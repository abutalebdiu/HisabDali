<?php

// M29.01 A person tells what something cost at a market (/panel/price_reports). The prices themselves are shown by M29.02 (/panel/market_prices).
// Added by hand (batch 25). Loaded by routes/panel.php inside its group. Only while M29 is on for the business.

use App\Modules\MarketPrices\Controllers\PriceReportController;
use Illuminate\Support\Facades\Route;

Route::controller(PriceReportController::class)->prefix('price_reports')->name('price_reports.')->middleware(['module:M29', 'permission:agri.market.price.create'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->name('store')->middleware('throttle:30,1,price_reports');
    Route::get('/market', 'market')->name('market');
    Route::post('/market', 'marketStore')->name('market.store')->middleware('throttle:30,1,price_reports');
});
