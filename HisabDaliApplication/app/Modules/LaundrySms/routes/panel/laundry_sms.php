<?php

// M43.06 Telling customers of a laundry that their clothes are ready (/panel/laundry_sms): the list of the day, the SMS switch with
// limits, days and words. Added by hand (batch 27). Loaded by routes/panel.php inside its group. Only while M43 is on for the business.

use App\Modules\LaundrySms\Controllers\LaundrySmsController;
use App\Modules\LaundrySms\Controllers\LaundrySmsSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('laundry_sms')->name('laundry_sms.')->middleware(['module:M43', 'permission:service.laundry.order.view'])->group(function () {
    Route::get('/', [LaundrySmsController::class, 'index'])->name('index');
    // Who may press: checked in the controller (any one of a few keys).
    Route::post('/mark', [LaundrySmsController::class, 'mark'])->name('mark');
    Route::delete('/told/{message}', [LaundrySmsController::class, 'undo'])->name('undo')->whereUuid('message');
    Route::post('/consent/{party}', [LaundrySmsController::class, 'consent'])->name('consent')->whereUuid('party');

    Route::middleware('permission:service.laundry.sms.manage')->group(function () {
        Route::get('/settings', [LaundrySmsSettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [LaundrySmsSettingsController::class, 'update'])->name('settings.save');
    });
});
