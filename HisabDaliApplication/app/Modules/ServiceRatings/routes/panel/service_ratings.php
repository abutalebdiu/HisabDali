<?php

// M81.12 Ratings and standing of the open business as a provider. Added by hand (batch 24). Loaded by routes/panel.php inside its group:
// /panel/service_ratings, route names panel.service_ratings.*. Whoever sees bookings reads it, whoever answers them writes.

use App\Modules\ServiceRatings\Controllers\ProviderRatingController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_ratings')->name('service_ratings.')->controller(ProviderRatingController::class)->middleware(['module:M81', 'permission:commerce.service.booking.view'])->group(function () {
    Route::get('/', 'index')->name('index');

    Route::middleware(['permission:commerce.service.booking.answer', 'throttle:30,1,service-ratings-panel'])->group(function () {
        Route::post('/bookings/{number}', 'rate')->name('rate')->where('number', 'SB-[0-9]{6}-[0-9]{4,6}');
        Route::post('/marks/{mark}', 'object')->name('object')->whereUuid('mark');
        Route::post('/{rating}/answer', 'answer')->name('answer')->whereUuid('rating');
        Route::post('/{rating}/report', 'report')->name('report')->whereUuid('rating');
    });
});
