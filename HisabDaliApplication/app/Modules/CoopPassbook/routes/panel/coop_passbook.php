<?php

// M49.04 Passbooks of the members of an association and the report of the society (/panel/coop_passbook, /panel/coop_report). Loaded by routes/panel.php
// inside its group. Only while M49 is on. Added by hand (batch 30).

use App\Modules\CoopPassbook\Controllers\PassbookController;
use App\Modules\CoopPassbook\Controllers\SocietyReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('coop_passbook')->name('coop_passbook.')->middleware('module:M49')->whereUuid('party')->controller(PassbookController::class)->group(function () {
    Route::middleware('permission:community.association.passbook.sms')->group(function () {
        Route::get('/sms', 'sms')->name('sms');
        Route::post('/sms', 'sendSms')->name('sms.send');
    });

    Route::post('/sms/monthly', 'monthly')->middleware('permission:community.association.share.manage')->name('sms.monthly');

    Route::middleware('permission:community.association.passbook.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{party}', 'show')->name('show');
        Route::get('/{party}/print', 'paper')->name('print');
        Route::post('/{party}/printed', 'printed')->name('printed');
    });
});

Route::get('/coop_report', [SocietyReportController::class, 'index'])->middleware(['module:M49', 'permission:community.association.passbook.view'])->name('coop_report.index');
