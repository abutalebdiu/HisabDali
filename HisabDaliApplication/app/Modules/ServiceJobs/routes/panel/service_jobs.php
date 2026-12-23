<?php

// M81.06, M81.07 The provider's buttons on a job. Added by hand (batch 23). Loaded by routes/panel.php inside its group: URL
// /panel/service_bookings/{number}/…, route names panel.service_work.*; needs M81 on. The page itself is panel.service_bookings.show.

use App\Modules\ServiceJobs\Controllers\ProviderJobController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_bookings/{number}')->name('service_work.')->middleware(['module:M81', 'permission:commerce.service.job.work'])->controller(ProviderJobController::class)->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
    Route::post('/depart', 'depart')->name('depart');
    // A code of four digits: few tries a minute, whatever the count on it says.
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/start', 'start')->name('start');
        Route::post('/finish', 'finish')->name('finish');
    });
    Route::post('/absent', 'absent')->name('absent');
    Route::post('/quotes', 'quote')->name('quote');
    Route::post('/quotes/{quote}/back', 'takeBack')->name('quote_back')->whereUuid('quote');
});
