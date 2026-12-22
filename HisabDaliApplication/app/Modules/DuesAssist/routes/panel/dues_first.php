<?php

// M36.05 Whom to remind first, and the drafted message. Added by hand (batch 15). Loaded by routes/panel.php:
// URL /panel/dues_first, route names panel.dues_first.*. The key is the one of the SMS reminders (M10.05).

use App\Modules\DuesAssist\Controllers\DuesFirstController;
use Illuminate\Support\Facades\Route;

Route::prefix('dues_first')->name('dues_first.')->middleware('permission:core.party.reminder.create')->controller(DuesFirstController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{party}', 'show')->name('show')->whereUuid('party');
    Route::post('/{party}/draft', 'draft')->name('draft')->whereUuid('party');
    Route::post('/{party}/preview', 'preview')->name('preview')->whereUuid('party');
    Route::post('/{party}/send', 'send')->name('send')->whereUuid('party');
    Route::post('/{party}/promise', 'promise')->name('promise')->whereUuid('party');
    Route::delete('/{party}/promise', 'dropPromise')->name('promise_drop')->whereUuid('party');
});
