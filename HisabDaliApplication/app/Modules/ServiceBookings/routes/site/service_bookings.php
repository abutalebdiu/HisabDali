<?php

// M81.04, M81.05 What a buyer does with a booking of a service. Added by hand (batch 22). Loaded by routes/site.php; the form (services.book)
// and the page of a booking (services.booking) stand there with the other pages of the services.

use App\Modules\ServiceBookings\Controllers\BuyerBookingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(BuyerBookingController::class)->group(function () {
    Route::get('/account/bookings', 'index')->name('account.bookings');

    Route::prefix('services/bookings/{number}')->name('services.booking.')->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
        Route::post('/pick', 'pick')->name('pick')->middleware(['mobile.proved', 'throttle:10,1,services']);
        Route::post('/cancel', 'cancel')->name('cancel')->middleware('throttle:10,1,services');
        Route::get('/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');
    });
});
