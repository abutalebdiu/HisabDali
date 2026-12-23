<?php

// M80.15 Opinions about people who post ads. Added by hand (batch 24). Loaded by routes/site.php (Modules::routeFiles('site')).
// Whose talk and whose opinion it is says the controller; none is bound to a route.

use App\Modules\AdRatings\Controllers\MyAdRatingController;
use App\Modules\AdRatings\Controllers\PublicAdRatingController;
use Illuminate\Support\Facades\Route;

Route::get('/ads/u/{user}/opinions', [PublicAdRatingController::class, 'index'])->name('ads.person.ratings')->whereUuid('user');

Route::prefix('account/ad_ratings')->name('account.ad_ratings.')->controller(MyAdRatingController::class)->middleware('auth')->whereUuid(['chat', 'rating', 'ad'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/about/{chat}', 'write')->name('write');
    Route::middleware('throttle:20,1,ad_ratings')->group(function () {
        Route::post('/about/{chat}', 'save')->name('save')->middleware('mobile.proved');
        Route::post('/{rating}/answer', 'answer')->name('answer');
        Route::post('/{rating}/report', 'report')->name('report');
        Route::post('/ask/{ad}', 'ask')->name('ask');
    });
});
