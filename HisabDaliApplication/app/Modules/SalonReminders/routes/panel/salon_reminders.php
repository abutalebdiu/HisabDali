<?php

// M42.06 Reminders to the customers of a salon (/panel/salon_reminders): the list of the day, the rules with the SMS switch, the
// count of a month. Added by hand (batch 26). Loaded by routes/panel.php inside its group. Only while M42 is on for the business.

use App\Modules\SalonReminders\Controllers\SalonReminderController;
use App\Modules\SalonReminders\Controllers\SalonReminderRuleController;
use Illuminate\Support\Facades\Route;

Route::prefix('salon_reminders')->name('salon_reminders.')->middleware('module:M42')->group(function () {
    // Who may open and press: checked in the controller (any one of two keys).
    Route::get('/', [SalonReminderController::class, 'index'])->name('index');
    Route::post('/mark', [SalonReminderController::class, 'mark'])->name('mark');
    Route::delete('/told/{reminder}', [SalonReminderController::class, 'undo'])->name('undo')->whereUuid('reminder');

    Route::middleware('permission:service.salon.reminder.manage')->group(function () {
        Route::get('/report', [SalonReminderController::class, 'report'])->name('report');
        Route::get('/rules', [SalonReminderRuleController::class, 'index'])->name('rules');
        Route::put('/sms', [SalonReminderRuleController::class, 'sms'])->name('sms');
        Route::get('/rules/create', [SalonReminderRuleController::class, 'create'])->name('rules.create');
        Route::post('/rules', [SalonReminderRuleController::class, 'store'])->name('rules.store');
        Route::get('/rules/{rule}/edit', [SalonReminderRuleController::class, 'edit'])->name('rules.edit');
        Route::put('/rules/{rule}', [SalonReminderRuleController::class, 'update'])->name('rules.update');
        Route::post('/rules/{rule}/turn', [SalonReminderRuleController::class, 'turn'])->name('rules.turn');
        Route::delete('/rules/{rule}', [SalonReminderRuleController::class, 'destroy'])->name('rules.destroy');
    });
});
