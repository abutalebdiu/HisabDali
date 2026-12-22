<?php

// M80.08 Reporting an ad. Added by hand (batch 20). Loaded by routes/site.php (Modules::routeFiles('site')). Only with a login and a
// proved mobile; one that is not shown to everybody is not found (AdReportController).

use App\Modules\AdReview\Controllers\AdReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('ads/{slug}')->name('ads.')->controller(AdReportController::class)->where(['slug' => '[a-z0-9-]+'])->middleware(['auth', 'mobile.proved'])->group(function () {
    Route::get('/report', 'create')->name('report');
    Route::post('/report', 'store')->name('report.store')->middleware('throttle:20,1,ads-report');
    Route::get('/reported', 'done')->name('reported');
});
