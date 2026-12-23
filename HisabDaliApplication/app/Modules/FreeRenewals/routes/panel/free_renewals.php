<?php

// M47.05 Renewals of domains, hosting and the like of clients. Added by hand (batch 29). Loaded by routes/panel.php inside its group:
// /panel/free_renewals, names panel.free_renewals.*. Only while M47 is on for the business.

use App\Modules\FreeRenewals\Controllers\RenewalController;
use Illuminate\Support\Facades\Route;

Route::prefix('free_renewals')->name('free_renewals.')->middleware(['module:M47', 'permission:service.freelance.renewal.view'])->group(function () {
    Route::get('/', [RenewalController::class, 'index'])->name('index');
    Route::get('/{renewal}', [RenewalController::class, 'show'])->name('show')->whereUuid('renewal');

    Route::middleware('permission:service.freelance.renewal.manage')->group(function () {
        Route::get('/create', [RenewalController::class, 'create'])->name('create');
        Route::post('/', [RenewalController::class, 'store'])->name('store');
        Route::post('/settings', [RenewalController::class, 'settings'])->name('settings');
        Route::get('/{renewal}/edit', [RenewalController::class, 'edit'])->name('edit')->whereUuid('renewal');
        Route::put('/{renewal}', [RenewalController::class, 'update'])->name('update')->whereUuid('renewal');
        Route::post('/{renewal}/renew', [RenewalController::class, 'renew'])->name('renew')->whereUuid('renewal');
        Route::post('/{renewal}/end', [RenewalController::class, 'end'])->name('end')->whereUuid('renewal');
        Route::post('/steps/{step}/undo', [RenewalController::class, 'undo'])->name('undo')->whereUuid('step');
    });
});
