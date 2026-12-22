<?php

// M80.07, M80.08 Looking at personal ads, reports about them, and people hidden or shut out. Added by hand (batch 20). Loaded by
// routes/admin.php inside its group: URL /admin/ads, /admin/ad_reports, /admin/ad_people. Pictures and the rules of ads stand in
// app/Modules/Classifieds/routes/admin/ads.php.

use App\Modules\AdReview\Controllers\AdPeopleController;
use App\Modules\AdReview\Controllers\AdReportDeskController;
use App\Modules\AdReview\Controllers\AdReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('ads')->name('ads.')->controller(AdReviewController::class)->whereUuid('ad')->group(function () {
    Route::middleware('permission:admin.ad.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{ad}', 'show')->name('show');
    });
    Route::middleware('permission:admin.ad.review')->group(function () {
        Route::post('/{ad}/approve', 'approve')->name('approve');
        Route::post('/{ad}/send-back', 'sendBack')->name('send_back');
        Route::post('/{ad}/refuse', 'refuse')->name('refuse');
        Route::post('/{ad}/looked', 'looked')->name('looked');
    });
    Route::post('/{ad}/take-down', 'takeDown')->name('take_down')->middleware('permission:admin.ad.update');
});

Route::prefix('ad_reports')->name('ad_reports.')->controller(AdReportDeskController::class)->where(['number' => '[A-Z]{1,6}-\d{2}-\d+'])->middleware('permission:admin.ad.review')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{number}', 'show')->name('show');
    Route::post('/{number}/fine', 'fine')->name('fine');
    Route::post('/{number}/down', 'down')->name('down')->middleware('permission:admin.ad.update');
    Route::post('/{number}/person', 'person')->name('person')->middleware('permission:admin.ad.sanction');
});

Route::prefix('ad_people')->name('ad_people.')->controller(AdPeopleController::class)->whereUuid(['user', 'sanction'])->group(function () {
    Route::middleware('permission:admin.ad.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{user}', 'show')->name('show');
    });
    Route::middleware('permission:admin.ad.sanction')->group(function () {
        Route::post('/{user}', 'give')->name('give');
        Route::post('/sanctions/{sanction}/lift', 'lift')->name('lift');
    });
});
