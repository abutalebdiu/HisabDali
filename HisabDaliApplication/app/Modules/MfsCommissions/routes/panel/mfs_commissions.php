<?php

// M65.03 The commission of an agent (/panel/mfs_commissions, names panel.mfs_commissions.*). Loaded by routes/panel.php inside its group. Only
// while M65 is on. Added by hand (batch 39).

use App\Modules\MfsCommissions\Controllers\MfsCommissionController;
use Illuminate\Support\Facades\Route;

Route::prefix('mfs_commissions')->name('mfs_commissions.')->middleware(['module:M65', 'permission:commerce.mfs_agent.commission.view'])->whereUuid('mfsCommission')->group(function () {
    Route::get('/', [MfsCommissionController::class, 'index'])->name('index');

    Route::middleware('permission:commerce.mfs_agent.commission.manage')->group(function () {
        Route::get('/received', [MfsCommissionController::class, 'create'])->name('create');
        Route::post('/received', [MfsCommissionController::class, 'store'])->name('store');
        Route::post('/received/{mfsCommission}/undo', [MfsCommissionController::class, 'undo'])->name('undo');
    });
});
