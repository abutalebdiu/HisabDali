<?php

// M47.01 Hours of a freelancer and the team. Added by hand (batch 29). Loaded by routes/panel.php: /panel/free_time, names panel.free_time.*.
// Whose hours they are is asked in the controller: without time.manage only the own ones.

use App\Modules\FreeTime\Controllers\FreeTimeController;
use Illuminate\Support\Facades\Route;

Route::prefix('free_time')->name('free_time.')->middleware(['module:M47', 'permission:service.freelance.time.record'])->controller(FreeTimeController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::post('/clock', 'start')->name('clock.start');
    Route::post('/clock/stop', 'stop')->name('clock.stop');
    Route::post('/clock/drop', 'drop')->name('clock.drop');
    Route::get('/{freeTime}/edit', 'edit')->name('edit')->whereUuid('freeTime');
    Route::put('/{freeTime}', 'update')->name('update')->whereUuid('freeTime');
    Route::delete('/{freeTime}', 'destroy')->name('destroy')->whereUuid('freeTime');

    Route::middleware('permission:service.freelance.time.manage')->group(function () {
        Route::get('/all', 'all')->name('all');
        Route::post('/all/approve', 'approve')->name('approve');
    });
});
