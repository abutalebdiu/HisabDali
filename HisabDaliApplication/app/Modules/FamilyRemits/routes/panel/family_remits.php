<?php

// M53.04 Money sent from abroad (/panel/family_remits, names panel.family_remits.*). Added by hand (batch 33). Loaded by routes/panel.php inside its
// group; only while M53 is on. Inside, the pages ask Family\Support\FamilyRights for who sees everything of the family.

use App\Modules\FamilyRemits\Controllers\FamilyRemitController;
use App\Modules\FamilyRemits\Controllers\FamilyRemitReportController;
use App\Modules\FamilyRemits\Controllers\FamilyRemitTickController;
use Illuminate\Support\Facades\Route;

Route::prefix('family_remits')->name('family_remits.')->middleware(['module:M53', 'permission:home.family.remit.view'])->whereUuid('familyRemit')->group(function () {
    Route::controller(FamilyRemitReportController::class)->group(function () {
        Route::get('/report', 'index')->name('report');
        Route::get('/report/print', 'paper')->name('report.print');
        Route::get('/report/export', 'export')->name('report.export');
        Route::get('/{familyRemit}/print', 'onePaper')->name('print');
        Route::get('/{familyRemit}/export', 'oneExport')->name('export');
    });

    Route::middleware('permission:home.family.remit.record')->group(function () {
        Route::controller(FamilyRemitController::class)->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/adopt', 'adopt')->name('adopt');
        });
        Route::controller(FamilyRemitTickController::class)->group(function () {
            Route::get('/ticks', 'index')->name('ticks');
            Route::post('/ticks', 'store')->name('ticks.store');
            Route::post('/untick', 'untick')->name('untick');
        });
    });

    Route::controller(FamilyRemitController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{familyRemit}', 'show')->name('show');

        Route::middleware('permission:home.family.remit.manage')->group(function () {
            Route::get('/{familyRemit}/edit', 'edit')->name('edit');
            Route::put('/{familyRemit}', 'update')->name('update');
            Route::post('/{familyRemit}/undo', 'undo')->name('undo');
            Route::post('/setting', 'setting')->name('setting');
        });
    });
});
