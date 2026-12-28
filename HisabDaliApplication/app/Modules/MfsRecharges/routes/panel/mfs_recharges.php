<?php

// M65.04 Recharge (/panel/mfs_recharges, names panel.mfs_recharges.*). Loaded by routes/panel.php inside its group. Only while M65 is on. No
// number of a customer goes in or out anywhere here. Added by hand (batch 39).

use App\Modules\MfsRecharges\Controllers\MfsRechargeController;
use Illuminate\Support\Facades\Route;

Route::prefix('mfs_recharges')->name('mfs_recharges.')->middleware('module:M65')->whereUuid(['entry', 'rechargeLoad'])->group(function () {
    Route::get('/report', [MfsRechargeController::class, 'report'])->name('report')->middleware('permission:commerce.mfs_agent.float.view');

    Route::middleware('permission:commerce.mfs_agent.entry.create')->group(function () {
        Route::get('/', [MfsRechargeController::class, 'index'])->name('index');
        Route::post('/', [MfsRechargeController::class, 'store'])->name('store');
        Route::post('/sold/{entry}/undo', [MfsRechargeController::class, 'undo'])->name('undo');
        Route::get('/loads', [MfsRechargeController::class, 'loads'])->name('loads');
        Route::post('/loads', [MfsRechargeController::class, 'load'])->name('loads.store');
        Route::post('/loads/{rechargeLoad}/undo', [MfsRechargeController::class, 'undoLoad'])->name('loads.undo')->middleware('permission:commerce.mfs_agent.entry.manage');
    });
});
