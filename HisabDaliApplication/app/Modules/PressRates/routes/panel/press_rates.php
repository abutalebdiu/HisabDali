<?php

// M46.02 Rates of a printing press on one page (/panel/press_rates, names panel.press_rates.*). Added by hand (batch 28). Loaded by
// routes/panel.php inside its group. Only while M46 is on for the business.

use App\Modules\PressRates\Controllers\PressRateController;
use Illuminate\Support\Facades\Route;

Route::prefix('press_rates')->name('press_rates.')->middleware(['module:M46', 'permission:service.press.rate.manage'])->controller(PressRateController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/settings', 'settings')->name('settings');
    Route::put('/settings', 'saveSettings')->name('settings.save');
    Route::get('/samples', 'samples')->name('samples');
    Route::post('/samples', 'takeSamples')->name('samples.take');
});
