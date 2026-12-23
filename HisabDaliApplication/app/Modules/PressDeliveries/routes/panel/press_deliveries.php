<?php

// M46.03 Deliveries of a printing press (/panel/press_deliveries, names panel.press_deliveries.*). Added by hand (batch 29). Loaded by routes/panel.php
// inside its group. Only while M46 is on for the business.

use App\Modules\PressDeliveries\Controllers\PressDeliveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('press_deliveries')->name('press_deliveries.')->middleware(['module:M46', 'permission:service.press.job.view'])->whereUuid(['pressDelivery', 'pressJob'])->controller(PressDeliveryController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{pressDelivery}/slip', 'slip')->name('slip');
    Route::post('/jobs/{pressJob}', 'store')->name('store')->middleware('permission:service.press.delivery.create');
    Route::post('/{pressDelivery}/back', 'takeBack')->name('back')->middleware('permission:service.press.delivery.manage');
});
