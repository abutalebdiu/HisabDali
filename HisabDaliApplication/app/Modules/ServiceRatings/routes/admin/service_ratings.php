<?php

// M81.12 Ratings, marks and standing of providers for HisabDali. Added by hand (batch 24). Loaded by routes/admin.php inside its group:
// /admin/service_ratings, route names admin.service_ratings.*. The rules are at /admin/settings/services#rating.

use App\Modules\ServiceRatings\Controllers\AdminRatingController;
use App\Modules\ServiceRatings\Controllers\AdminStandingController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_ratings')->name('service_ratings.')->whereUuid(['rating', 'provider', 'mark', 'step'])->group(function () {
    Route::middleware('permission:admin.service_rating.view')->group(function () {
        Route::get('/', [AdminRatingController::class, 'index'])->name('index');
        Route::get('/providers/{provider}', [AdminStandingController::class, 'show'])->name('provider');
        Route::get('/{rating}', [AdminRatingController::class, 'show'])->name('show');
    });
    Route::middleware('permission:admin.service_rating.moderate')->group(function () {
        Route::post('/{rating}/keep', [AdminRatingController::class, 'keep'])->name('keep');
        Route::post('/{rating}/hide', [AdminRatingController::class, 'hide'])->name('hide');
        Route::post('/{rating}/show_again', [AdminRatingController::class, 'showAgain'])->name('show_again');
        Route::post('/providers/{provider}/step', [AdminStandingController::class, 'put'])->name('step');
        Route::post('/steps/{step}/end', [AdminStandingController::class, 'end'])->name('step_end');
        Route::post('/marks/{mark}/take_away', [AdminStandingController::class, 'takeAway'])->name('mark_take');
        Route::post('/marks/{mark}/keep', [AdminStandingController::class, 'keepMark'])->name('mark_keep');
    });
});
