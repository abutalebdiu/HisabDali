<?php

use App\Modules\Parties\Controllers\DuesAgeController;
use App\Modules\Parties\Controllers\PartyController;
use App\Modules\Parties\Controllers\ReminderController;
use App\Modules\Parties\Controllers\ReminderSettingsController;
use Illuminate\Support\Facades\Route;

// M10.01 Parties and dues. URL /panel/parties, route names panel.parties.*.
// Batch 5: M10.04 role close/open, M10.06 dues age, M10.05 SMS reminders and settings.
// The fixed paths come before /{party} so they are not read as a party id.
// New keys (core.party.ledger.view, core.party.reminder.create/.update,
// core.party.credit_limit.approve) are asked for in the batch report.
Route::prefix('parties')->name('parties.')->group(function () {
    Route::get('/', [PartyController::class, 'index'])->name('index')->middleware('permission:core.party.party.view');
    Route::get('/create', [PartyController::class, 'create'])->name('create')->middleware('permission:core.party.party.create');
    Route::post('/', [PartyController::class, 'store'])->name('store')->middleware('permission:core.party.party.create');

    // Batch 51: whose number is this? For the forms that only show the last digits. An answer holds ids and masked labels.
    Route::get('/find', [\App\Modules\Parties\Controllers\PartyFindController::class, 'find'])->name('find')
        ->middleware(['permission:'.implode(',', \App\Modules\Parties\Controllers\PartyFindController::KEYS), 'throttle:'.(int) \App\Modules\Parties\Support\PartiesSettings::get('find_per_minute').',1']);

    // M10.06 Dues age list (BR-M10.06-03).
    Route::get('/dues-age', [DuesAgeController::class, 'index'])->name('dues_age')->middleware('permission:core.party.ledger.view');

    // M10.05 Reminders: the not-reminded list, send now (pick, preview, send), the owner's settings.
    Route::get('/reminders', [ReminderController::class, 'index'])->name('reminders')->middleware('permission:core.party.reminder.create');
    Route::get('/reminders/send', [ReminderController::class, 'create'])->name('reminder_create')->middleware('permission:core.party.reminder.create');
    Route::post('/reminders/preview', [ReminderController::class, 'preview'])->name('reminder_preview')->middleware('permission:core.party.reminder.create');
    Route::post('/reminders/send', [ReminderController::class, 'send'])->name('reminder_send')->middleware('permission:core.party.reminder.create');
    Route::get('/reminder-settings', [ReminderSettingsController::class, 'edit'])->name('reminder_settings')->middleware('permission:core.party.reminder.update');
    Route::put('/reminder-settings', [ReminderSettingsController::class, 'update'])->name('reminder_settings_update')->middleware('permission:core.party.reminder.update');

    Route::get('/{party}', [PartyController::class, 'show'])->name('show')->middleware('permission:core.party.party.view');
    Route::get('/{party}/edit', [PartyController::class, 'edit'])->name('edit')->middleware('permission:core.party.party.update');
    Route::put('/{party}', [PartyController::class, 'update'])->name('update')->middleware('permission:core.party.party.update');
    Route::post('/{party}/archive', [PartyController::class, 'archive'])->name('archive')->middleware('permission:core.party.party.update');
    Route::post('/{party}/restore', [PartyController::class, 'restore'])->name('restore')->middleware('permission:core.party.party.update');
    Route::delete('/{party}', [PartyController::class, 'destroy'])->name('destroy')->middleware('permission:core.party.party.delete');

    // M10.05 (batch 50): the link to his account in a statement SMS.
    Route::post('/{party}/statement-link/stop', [\App\Modules\Parties\Controllers\StatementLinkController::class, 'stop'])->name('statement_link_stop')->middleware('permission:core.party.reminder.create');

    // M10.04 Close a role / open it again (FR-M10.04-04).
    Route::post('/{party}/roles/{role}/close', [PartyController::class, 'closeRole'])->name('role_close')->whereAlpha('role')->middleware('permission:core.party.party.update');
    Route::post('/{party}/roles/{role}/open', [PartyController::class, 'openRole'])->name('role_open')->whereAlpha('role')->middleware('permission:core.party.party.update');
});
