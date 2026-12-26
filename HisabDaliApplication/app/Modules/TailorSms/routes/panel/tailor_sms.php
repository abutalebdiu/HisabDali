<?php

// M62.03 Telling customers of a tailor that their clothes are ready (/panel/tailor_sms): the list of the day, the SMS switch with
// limits and words. Added by hand (batch 37). Loaded by routes/panel.php inside its group. Only while M62 is on for the business.

use App\Modules\TailorSms\Controllers\TailorSmsController;
use App\Modules\TailorSms\Controllers\TailorSmsSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('tailor_sms')->name('tailor_sms.')->middleware(['module:M62', 'permission:commerce.tailoring.order.view'])->group(function () {
    Route::get('/', [TailorSmsController::class, 'index'])->name('index');
    // Who may press: checked in the controller (any one of a few keys).
    Route::post('/mark', [TailorSmsController::class, 'mark'])->name('mark');
    Route::delete('/told/{message}', [TailorSmsController::class, 'undo'])->name('undo')->whereUuid('message');
    Route::post('/consent/{party}', [TailorSmsController::class, 'consent'])->name('consent')->whereUuid('party');

    Route::middleware('permission:commerce.tailoring.sms.manage')->group(function () {
        Route::get('/settings', [TailorSmsSettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [TailorSmsSettingsController::class, 'update'])->name('settings.save');
    });
});
