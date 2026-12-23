<?php

// M35.04 Messages from QR pages that a business reported, senders HisabDali stopped, and the limits. Added by hand (batch 23). Loaded by
// routes/admin.php inside its group: URL /admin/qr_messages, route names admin.qr_messages.*; opened from /admin/qr_codes.

use App\Modules\QrMessages\Controllers\AdminQrMessageController;
use Illuminate\Support\Facades\Route;

Route::prefix('qr_messages')->name('qr_messages.')->controller(AdminQrMessageController::class)->whereUuid(['message', 'report', 'line', 'block'])->group(function () {
    Route::middleware('permission:admin.qr.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{message}', 'show')->name('show');
        Route::get('/{message}/photo/{line}', 'photo')->name('photo');
    });
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
    Route::middleware('permission:admin.qr.stop')->group(function () {
        Route::post('/{message}/reports/{report}', 'close')->name('close');
        Route::post('/blocks/{block}/let_again', 'letAgain')->name('let_again');
    });
});
