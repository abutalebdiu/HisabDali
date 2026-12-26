<?php

// M63.03 Telling customers that their thing is repaired (/panel/repair_sms): the list of the day, the SMS switch with
// limits and words. Added by hand (batch 38). Loaded by routes/panel.php inside its group. Only while M63 is on for the business.

use App\Modules\RepairSms\Controllers\RepairSmsController;
use App\Modules\RepairSms\Controllers\RepairSmsSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('repair_sms')->name('repair_sms.')->middleware(['module:M63', 'permission:commerce.phone_shop.repair.view'])->group(function () {
    Route::get('/', [RepairSmsController::class, 'index'])->name('index');
    // Who may press: checked in the controller (any one of a few keys).
    Route::post('/mark', [RepairSmsController::class, 'mark'])->name('mark');
    Route::delete('/told/{message}', [RepairSmsController::class, 'undo'])->name('undo')->whereUuid('message');
    Route::post('/consent/{party}', [RepairSmsController::class, 'consent'])->name('consent')->whereUuid('party');

    Route::middleware('permission:commerce.phone_shop.sms.manage')->group(function () {
        Route::get('/settings', [RepairSmsSettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [RepairSmsSettingsController::class, 'update'])->name('settings.save');
    });
});
