<?php

// M20.03 Reviews at HisabDali. Added by hand (batch 17). Loaded by routes/admin.php inside its group: URL /admin/reviews,
// route names admin.reviews.*; the limits need admin.settings.update.

use App\Modules\ShopReviews\Controllers\AdminReviewController;
use App\Modules\ShopReviews\Support\ReviewPhotos;
use Illuminate\Support\Facades\Route;

Route::prefix('reviews')->name('reviews.')->controller(AdminReviewController::class)->whereUuid('review')->group(function () {
    Route::middleware('permission:admin.review.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{review}', 'show')->name('show');
        Route::get('/{review}/photos/{photo}/{size}', 'photo')->name('photo')->whereUuid('photo')->whereIn('size', array_keys(ReviewPhotos::SIZES));
    });
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
    Route::middleware('permission:admin.review.decide')->group(function () {
        Route::post('/{review}/keep', 'keep')->name('keep');
        Route::post('/{review}/hide', 'hide')->name('hide');
        Route::post('/{review}/show_again', 'showAgain')->name('show_again');
    });
});
