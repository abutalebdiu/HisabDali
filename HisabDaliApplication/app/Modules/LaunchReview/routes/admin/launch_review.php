<?php

// M26.05 The security review before the shop opens to everybody. Added by hand (batch 18). Loaded by routes/admin.php inside its group:
// URL /admin/launch_review, route names admin.launch_review.*. Super and operations look and work on findings; only super signs,
// accepts a small finding, and opens or closes the shop.

use App\Modules\LaunchReview\Controllers\LaunchFindingController;
use App\Modules\LaunchReview\Controllers\LaunchReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('launch_review')->name('launch_review.')->group(function () {
    Route::controller(LaunchReviewController::class)->group(function () {
        Route::middleware('permission:admin.launch_review.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/settings', 'settings')->name('settings');
            Route::get('/past/{review}', 'show')->whereUuid('review')->name('show');
        });
        Route::middleware('permission:admin.launch_review.update')->group(function () {
            Route::post('/start', 'start')->name('start')->middleware('throttle:6,1');
            Route::post('/check', 'check')->name('check')->middleware('throttle:6,1');
            Route::post('/points', 'point')->name('point');
        });
        Route::middleware('permission:admin.launch_review.sign')->group(function () {
            Route::post('/sign', 'sign')->name('sign');
            Route::post('/end', 'end')->name('end');
            Route::post('/shop', 'shop')->name('shop');
            Route::put('/settings', 'saveSettings')->name('settings.save');
        });
    });

    Route::controller(LaunchFindingController::class)->prefix('findings')->name('findings.')->group(function () {
        Route::middleware('permission:admin.launch_review.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{finding}', 'show')->whereUuid('finding')->name('show');
        });
        Route::middleware('permission:admin.launch_review.update')->group(function () {
            Route::get('/new', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{finding}', 'update')->whereUuid('finding')->name('update');
            Route::post('/{finding}/{step}', 'step')->whereUuid('finding')->whereIn('step', ['fixed', 'confirm', 'reopen'])->name('step');
        });
        Route::post('/{finding}/accept', 'accept')->whereUuid('finding')->name('accept')->middleware('permission:admin.launch_review.sign');
    });
});
