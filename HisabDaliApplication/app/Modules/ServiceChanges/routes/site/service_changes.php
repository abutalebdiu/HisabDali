<?php

// M81.08 The buyer changes the time of a booking or answers the provider; cancelling stays at services.booking.cancel. Added by hand (batch 23). Loaded by routes/site.php.

use App\Modules\ServiceChanges\Controllers\BuyerMoveController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:20,1'])->controller(BuyerMoveController::class)->prefix('services/bookings/{number}/time')->name('services.booking.time.')->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
    Route::post('/', 'ask')->name('ask');
    Route::post('/{move}/{what}', 'answer')->name('answer')->whereUuid('move')->whereIn('what', ['agree', 'refuse', 'take_back']);
});
