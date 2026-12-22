<?php

// M35.02 QR codes at HisabDali: look one up, stop it with a reason, sticker sizes. Added by hand (batch 18). Loaded by routes/admin.php
// inside its group: URL /admin/qr_codes, route names admin.qr_codes.*.

use App\Modules\QrCodes\Controllers\AdminQrCodeController;
use Illuminate\Support\Facades\Route;

Route::prefix('qr_codes')->name('qr_codes.')->controller(AdminQrCodeController::class)->group(function () {
    Route::middleware('permission:admin.qr.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{code}', 'show')->name('show')->whereUuid('code');
    });
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
    Route::middleware('permission:admin.qr.stop')->whereUuid('code')->group(function () {
        Route::post('/{code}/stop', 'stop')->name('stop');
        Route::post('/{code}/resume', 'resume')->name('resume');
    });
});
