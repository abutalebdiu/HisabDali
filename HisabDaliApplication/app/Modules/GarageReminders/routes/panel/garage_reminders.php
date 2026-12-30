<?php

// M84.05 The next service of customers' vehicles, and SMS of a garage. Loaded by routes/panel.php inside its group: URL /panel/garage_reminders
// and /panel/garage_sms. Only while M84 is on. Written by hand (batch 47): the list is one of days and km with calls and SMS, not a plain table.

use App\Modules\GarageReminders\Controllers\GarageReminderController;
use App\Modules\GarageReminders\Controllers\GarageSmsController;
use Illuminate\Support\Facades\Route;

Route::prefix('garage_reminders')->name('garage_reminders.')->controller(GarageReminderController::class)->middleware('module:M84')->group(function () {
    Route::middleware('permission:service.garage.reminder.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{garageReminder}', 'show')->name('show')->whereUuid('garageReminder');
    });

    Route::middleware('permission:'.implode(',', GarageReminderController::WORKS))->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::put('/{garageReminder}', 'update')->name('update')->whereUuid('garageReminder');
        Route::post('/{garageReminder}/close', 'close')->name('close')->whereUuid('garageReminder');
        Route::post('/{garageReminder}/reopen', 'reopen')->name('reopen')->whereUuid('garageReminder');
        Route::post('/{garageReminder}/told', 'told')->name('told')->whereUuid('garageReminder');
        Route::delete('/{garageReminder}/told', 'untold')->name('untold')->whereUuid('garageReminder');
        // It costs an SMS.
        Route::post('/{garageReminder}/sms', 'sms')->name('sms')->whereUuid('garageReminder')->middleware('permission:service.garage.reminder.manage');
    });
});

Route::prefix('garage_sms')->name('garage_sms.')->controller(GarageSmsController::class)->middleware('module:M84')->group(function () {
    Route::post('/consent/{party}', 'consent')->name('consent')->whereUuid('party')->middleware('permission:'.implode(',', GarageReminderController::WORKS));

    Route::middleware('permission:service.garage.reminder.manage')->group(function () {
        Route::get('/', 'edit')->name('settings');
        Route::put('/', 'update')->name('settings.save');
    });
});
