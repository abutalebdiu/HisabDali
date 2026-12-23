<?php

// M81.12 Ratings of services for the buyer and for everybody. Added by hand (batch 24). Loaded by routes/site.php (Modules::routeFiles('site')).

use App\Modules\ServiceRatings\Controllers\BuyerRatingController;
use App\Modules\ServiceRatings\Controllers\PublicRatingController;
use Illuminate\Support\Facades\Route;

Route::get('/services/providers/{slug}/ratings', [PublicRatingController::class, 'index'])->name('services.provider.ratings')->where('slug', '[a-z0-9-]+');

Route::middleware('auth')->controller(BuyerRatingController::class)->group(function () {
    Route::get('/account/service_ratings', 'index')->name('account.service_ratings');
    Route::middleware('throttle:20,1,service-ratings')->group(function () {
        Route::post('/services/bookings/{number}/rate', 'rate')->name('services.booking.rate')->where('number', 'SB-[0-9]{6}-[0-9]{4,6}');
        Route::post('/services/bookings/{number}/not_asked', 'deny')->name('services.booking.not_asked')->where('number', 'SB-[0-9]{6}-[0-9]{4,6}');
        Route::post('/account/service_ratings/marks/{mark}', 'object')->name('account.service_ratings.object')->whereUuid('mark');
    });
});
