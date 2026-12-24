<?php

// M52.06 Reports of a home (/panel/home_reports): the month, the year, and what there is and what is owed. Added by hand (batch 32). Loaded by
// routes/panel.php inside its group. No page here is public or shared by a link.

use App\Modules\HomeReports\Controllers\HomeReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('home_reports')->name('home_reports.')->middleware(['module:M52', 'permission:home.personal.report.view'])->controller(HomeReportController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/year', 'year')->name('year');
    Route::get('/wealth', 'wealth')->name('wealth');
});
