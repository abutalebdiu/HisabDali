<?php

// M38.06 The dues of drivers by age, the account of each, and who of them sees his own (/panel/driver_ledger).
// Added by hand (batch 24). Loaded by routes/panel.php inside its group. Only while M38 is on for the business.

use App\Modules\DriverLedger\Controllers\DriverLedgerController;
use App\Modules\DriverLedger\Controllers\DriverViewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M38', 'permission:transport.collection.deposit.view'])->prefix('driver_ledger')->name('driver_ledger.')->group(function () {
    Route::get('/', [DriverLedgerController::class, 'index'])->name('index');
    Route::get('/{driver}', [DriverLedgerController::class, 'show'])->name('show')->whereUuid('driver');

    Route::middleware('permission:transport.collection.driver_view.manage')->controller(DriverViewController::class)->group(function () {
        Route::post('/{driver}/view', 'open')->name('view.open')->whereUuid('driver')->middleware('throttle:20,1,driver-view');
        Route::post('/{driver}/view/confirm', 'confirm')->name('view.confirm')->whereUuid('driver');
        Route::post('/{driver}/view/same', 'same')->name('view.same')->whereUuid('driver');
        Route::delete('/{driver}/view', 'close')->name('view.close')->whereUuid('driver');
        Route::post('/{driver}/notes/{note}/answer', 'answer')->name('notes.answer')->whereUuid(['driver', 'note']);
        Route::post('/{driver}/notes/{note}/close', 'closeNote')->name('notes.close')->whereUuid(['driver', 'note']);
    });
});
