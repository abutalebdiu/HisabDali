<?php

// M35.01 to M35.03 QR codes of the business, its assets and its lots. Added by hand (batch 18). Loaded by routes/panel.php inside its
// group: URL /panel/qr_codes, route names panel.qr_codes.*. Only while module M35 is on. Which kinds somebody sees follows the right to
// see the record itself (QrSubjects::maySee).

use App\Modules\QrCodes\Controllers\QrCodeController;
use App\Modules\QrCodes\Controllers\QrUsualController;
use Illuminate\Support\Facades\Route;

Route::prefix('qr_codes')->name('qr_codes.')->middleware('module:M35')->group(function () {
    Route::controller(QrUsualController::class)->group(function () {
        Route::get('/usual', 'edit')->name('usual')->middleware('permission:core.qr.code.view');
        Route::put('/usual/{kind}', 'update')->name('usual.save')->whereIn('kind', ['business', 'asset', 'lot'])->middleware('permission:core.qr.code.update');
        Route::post('/consent', 'agree')->name('consent')->middleware('permission:core.qr.consent.update');
        Route::delete('/consent', 'withdraw')->name('consent.withdraw')->middleware('permission:core.qr.consent.update');
    });

    Route::controller(QrCodeController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:core.qr.code.view');
        Route::get('/create', 'create')->name('create')->middleware('permission:core.qr.code.create');
        Route::post('/', 'store')->name('store')->middleware('permission:core.qr.code.create');
        Route::get('/print', 'print')->name('print')->middleware('permission:core.qr.code.print');
        Route::whereUuid('code')->group(function () {
            Route::get('/{code}', 'show')->name('show')->middleware('permission:core.qr.code.view');
            Route::get('/{code}/picture', 'picture')->name('picture')->middleware('permission:core.qr.code.print');
            Route::put('/{code}', 'update')->name('update')->middleware('permission:core.qr.code.update');
            Route::post('/{code}/off', 'off')->name('off')->middleware('permission:core.qr.code.update');
            Route::post('/{code}/on', 'on')->name('on')->middleware('permission:core.qr.code.update');
            Route::post('/{code}/renew', 'renew')->name('renew')->middleware('permission:core.qr.code.update');
        });
    });
});
