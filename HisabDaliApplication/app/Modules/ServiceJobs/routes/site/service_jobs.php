<?php

// M81.06, M81.07 What a buyer does while a job goes on: a new code, nobody came, yes or no to a price. Added by hand (batch 23).
// Loaded by routes/site.php; the page itself is services.booking.

use App\Modules\ServiceJobs\Controllers\BuyerJobController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:20,1'])->prefix('services/bookings/{number}')->name('services.job.')->controller(BuyerJobController::class)->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
    Route::post('/codes/{kind}', 'code')->name('code')->whereIn('kind', ['start', 'finish']);
    Route::post('/no_show', 'noShow')->name('no_show');
    Route::post('/quotes/{quote}/yes', 'approve')->name('quote_yes')->whereUuid('quote');
    Route::post('/quotes/{quote}/no', 'refuse')->name('quote_no')->whereUuid('quote');
});
