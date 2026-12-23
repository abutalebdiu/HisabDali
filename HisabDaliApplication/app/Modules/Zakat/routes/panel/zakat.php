<?php

// M13.19 Zakat (/panel/zakat): the sheet of the business and one's own, what was given, the yearly reminder. Added by hand (batch 26). Loaded by
// routes/panel.php inside its group. M13 is on for every business. A person's own sheet is only for that person (Support\Sheets), anybody else gets 404.

use App\Modules\Zakat\Controllers\GivingController;
use App\Modules\Zakat\Controllers\ReminderController;
use App\Modules\Zakat\Controllers\SheetController;
use Illuminate\Support\Facades\Route;

Route::prefix('zakat')->name('zakat.')->middleware('permission:core.ledger.zakat.view')->group(function () {
    Route::get('/', [SheetController::class, 'index'])->name('index');
    Route::put('/reminder', [ReminderController::class, 'update'])->name('reminder');
    Route::get('/{sheet}', [SheetController::class, 'show'])->name('show')->whereUuid('sheet');

    Route::middleware('permission:core.ledger.zakat.manage')->group(function () {
        Route::post('/', [SheetController::class, 'store'])->name('store');
        Route::put('/{sheet}', [SheetController::class, 'update'])->name('update')->whereUuid('sheet');
        Route::post('/{sheet}/reopen', [SheetController::class, 'reopen'])->name('reopen')->whereUuid('sheet');
        Route::delete('/{sheet}', [SheetController::class, 'destroy'])->name('destroy')->whereUuid('sheet');
    });

    Route::middleware('permission:core.ledger.zakat.pay')->group(function () {
        Route::post('/{sheet}/payments', [GivingController::class, 'store'])->name('give')->whereUuid('sheet');
        Route::post('/{sheet}/payments/{payment}/undo', [GivingController::class, 'undo'])->name('undo')->whereUuid(['sheet', 'payment']);
    });
});
