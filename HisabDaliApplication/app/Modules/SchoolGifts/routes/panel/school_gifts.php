<?php

// M73.05 Donations, zakat and grants to a school or madrasa, and things that are given (/panel/school_gifts, names panel.school_gifts.*).
// Loaded by routes/panel.php inside its group. Only while M73 is on. Who gave what is private: every page needs gift.view. Added by hand (batch 43).

use App\Modules\SchoolGifts\Controllers\SchoolGiftController;
use App\Modules\SchoolGifts\Controllers\SchoolGiftReportController;
use App\Modules\SchoolGifts\Controllers\SchoolThingController;
use Illuminate\Support\Facades\Route;

Route::prefix('school_gifts')->name('school_gifts.')->middleware(['module:M73', 'permission:education.school.gift.view'])->whereUuid(['gift', 'thing', 'party'])->group(function () {
    [$record, $manage] = ['permission:education.school.gift.record', 'permission:education.school.gift.manage'];

    Route::controller(SchoolThingController::class)->prefix('things')->name('things.')->group(function () use ($record, $manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create')->middleware($record);
        Route::post('/', 'store')->name('store')->middleware($record);
        Route::get('/{thing}', 'show')->name('show');
        Route::get('/{thing}/receipt', 'receipt')->name('receipt');
        Route::post('/{thing}/cancel', 'cancel')->name('cancel')->middleware($manage);
    });

    Route::controller(SchoolGiftReportController::class)->group(function () {
        Route::get('/reports', 'index')->name('reports');
        Route::get('/reports/donors', 'donors')->name('reports.donors');
        Route::get('/donors/{party}/statement', 'statement')->name('statement');
    });

    Route::controller(SchoolGiftController::class)->group(function () use ($record, $manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create')->middleware($record);
        Route::post('/', 'store')->name('store')->middleware($record);
        Route::get('/{gift}', 'show')->name('show');
        Route::get('/{gift}/receipt', 'receipt')->name('receipt');
        Route::post('/{gift}/reverse', 'reverse')->name('reverse')->middleware($manage);
    });
});
