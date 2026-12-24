<?php

// M51.05 The annual report of a club, NGO or trust and the file for the audit (/panel/club_year, names panel.club_year.*). The form of its words began
// with "php artisan hisab:crud club_years"; the rest by hand (batch 32). {year} is the first day of the year. Only while M51 is on.

use App\Modules\ClubYear\Controllers\ClubYearController;
use Illuminate\Support\Facades\Route;

Route::prefix('club_year')->name('club_year.')->middleware(['module:M51', 'permission:community.club.report.view'])->controller(ClubYearController::class)->where(['year' => '\d{4}-\d{2}-01'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{year}', 'show')->name('show');
    Route::get('/{year}/paper', 'paper')->name('paper');
    Route::get('/{year}/excel', 'excel')->name('excel')->middleware('permission:core.report.report.export');

    Route::middleware('permission:community.club.report.manage')->group(function () {
        Route::get('/{year}/edit', 'edit')->name('edit');
        Route::put('/{year}', 'update')->name('update');
        Route::post('/{year}/finish', 'finish')->name('finish');
        Route::post('/{year}/reopen', 'reopen')->name('reopen');
        Route::get('/{year}/audit', 'audit')->name('audit');
        Route::get('/{year}/audit/file', 'file')->name('audit.file');
    });
});
