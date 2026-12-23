<?php

// M36.06 What looks unusual in the books (/panel/book_warnings): the list, "look now", the answers, and what the business wants to hear about.
// Added by hand (batch 24). Loaded by routes/panel.php inside its group. For every business; which warnings a person sees goes by WarningAccess.

use App\Modules\BookWarnings\Controllers\BookWarningController;
use App\Modules\BookWarnings\Controllers\BookWarningSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('book_warnings')->name('book_warnings.')->middleware('permission:core.report.warning.view')->group(function () {
    Route::get('/', [BookWarningController::class, 'index'])->name('index');
    Route::post('/look', [BookWarningController::class, 'look'])->name('look');

    Route::middleware('permission:core.report.warning.manage')->group(function () {
        Route::post('/{warning}/settle', [BookWarningController::class, 'settle'])->name('settle')->whereUuid('warning');
        Route::post('/{warning}/again', [BookWarningController::class, 'again'])->name('again')->whereUuid('warning');
        Route::get('/settings', [BookWarningSettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [BookWarningSettingsController::class, 'update'])->name('settings.save');
        Route::delete('/mutes/{mute}', [BookWarningSettingsController::class, 'unmute'])->name('unmute')->whereUuid('mute');
    });
});
