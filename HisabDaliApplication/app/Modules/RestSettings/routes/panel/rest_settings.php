<?php

// M82.05 VAT and service charge of a restaurant, set by the owner. Added by hand (batch 46). Loaded by routes/panel.php inside its
// group: /panel/rest_settings, names panel.rest_settings.*. The VAT part writes the common settings of M13.18.

use App\Modules\RestSettings\Controllers\RestSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('rest_settings')->name('rest_settings.')->middleware(['module:M82', 'permission:service.restaurant.bill.manage'])->controller(RestSettingsController::class)->group(function () {
    Route::get('/', 'edit')->name('edit');
    Route::put('/', 'update')->name('update');
});
