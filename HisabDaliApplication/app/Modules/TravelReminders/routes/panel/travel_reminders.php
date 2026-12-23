<?php

// M44.06 Reminders of journeys, papers and instalments (/panel/travel_reminders): what is ahead, what is missing in a group, whom to tell what,
// and the SMS switch with limits, days and words. Added by hand (batch 28). Loaded by routes/panel.php inside its group. Only while M44 is on.

use App\Modules\TravelReminders\Controllers\TravelReminderController;
use App\Modules\TravelReminders\Controllers\TravelReminderSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('travel_reminders')->name('travel_reminders.')->middleware(['module:M44', 'permission:service.travel.booking.view'])->group(function () {
    Route::get('/', [TravelReminderController::class, 'index'])->name('index');
    Route::get('/groups/{travelGroup}', [TravelReminderController::class, 'group'])->name('group')->whereUuid('travelGroup')->middleware('permission:service.travel.traveller.view');

    // Who may press: checked in the controller (any one of a few keys).
    Route::get('/tell', [TravelReminderController::class, 'tell'])->name('tell');
    Route::post('/mark', [TravelReminderController::class, 'mark'])->name('mark');
    Route::delete('/told/{message}', [TravelReminderController::class, 'undo'])->name('undo')->whereUuid('message');
    Route::post('/consent/{party}', [TravelReminderController::class, 'consent'])->name('consent')->whereUuid('party');

    Route::middleware('permission:service.travel.reminder.manage')->group(function () {
        Route::get('/settings', [TravelReminderSettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [TravelReminderSettingsController::class, 'update'])->name('settings.save');
    });
});
