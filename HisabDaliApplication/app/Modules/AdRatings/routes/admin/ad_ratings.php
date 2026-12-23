<?php

// M80.15 Opinions about people who post ads. Added by hand (batch 24). Loaded by routes/admin.php inside its group: URL /admin/ad_ratings,
// route names admin.ad_ratings.*. The limits stand with those of the ads (/admin/settings/ads#ratings).

use App\Modules\AdRatings\Controllers\AdminAdRatingController;
use Illuminate\Support\Facades\Route;

Route::prefix('ad_ratings')->name('ad_ratings.')->controller(AdminAdRatingController::class)->whereUuid('rating')->group(function () {
    Route::middleware('permission:admin.ad_rating.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{rating}', 'show')->name('show');
    });
    Route::middleware('permission:admin.ad_rating.moderate')->group(function () {
        Route::post('/{rating}/keep', 'keep')->name('keep');
        Route::post('/{rating}/hide', 'hide')->name('hide');
        Route::post('/{rating}/show_again', 'showAgain')->name('show_again');
    });
});
