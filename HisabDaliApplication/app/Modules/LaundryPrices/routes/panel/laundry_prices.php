<?php

// M43.02 Prices and rules of a laundry (/panel/laundry_prices). Added by hand (batch 27). Loaded by routes/panel.php inside its group.
// Only while M43 is on for the business.

use App\Modules\LaundryPrices\Controllers\LaundryPriceController;
use Illuminate\Support\Facades\Route;

Route::prefix('laundry_prices')->name('laundry_prices.')->middleware(['module:M43', 'permission:service.laundry.price.view'])->controller(LaundryPriceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/print', 'print')->name('print');

    Route::middleware('permission:service.laundry.price.manage')->group(function () {
        Route::put('/', 'save')->name('save');
        Route::get('/samples', 'samples')->name('samples');
        Route::post('/samples', 'takeSamples')->name('samples.take');
        Route::get('/settings', 'settings')->name('settings');
        Route::put('/settings', 'saveSettings')->name('settings.save');
    });
});
