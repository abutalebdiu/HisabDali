<?php

// M81.05 Bookings of services, for the provider. Added by hand (batch 22). Loaded by routes/panel.php inside its group: URL
// /panel/service_bookings, route names panel.service_bookings.*; needs M81 on.

use App\Modules\ServiceBookings\Controllers\ProviderBookingController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_bookings')->name('service_bookings.')->middleware('module:M81')->controller(ProviderBookingController::class)->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
    Route::middleware('permission:commerce.service.booking.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{number}', 'show')->name('show');
        Route::get('/{number}/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');
    });
    Route::middleware('permission:commerce.service.booking.answer')->group(function () {
        Route::post('/{number}/confirm', 'confirm')->name('confirm');
        Route::post('/{number}/decline', 'decline')->name('decline');
        Route::post('/{number}/call_off', 'callOff')->name('call_off');
    });
});
