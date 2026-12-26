<?php

// M57.06, M13.05 Dues of one person set off against each other (/panel/set_offs). Added by hand (batch 35). Loaded by
// routes/panel.php inside its group. Any business with dadon or goods on credit uses it, so no module of its own.

use App\Modules\SetOffs\Controllers\SetOffController;
use Illuminate\Support\Facades\Route;

Route::prefix('set_offs')->name('set_offs.')->controller(SetOffController::class)->group(function () {
    Route::middleware('permission:core.ledger.loan.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
    });

    Route::get('/{voucher}', 'show')->name('show')->whereUuid('voucher')->middleware('permission:core.ledger.loan.view');
    Route::post('/{voucher}/undo', 'undo')->name('undo')->whereUuid('voucher')->middleware('permission:core.ledger.loan.reverse');
});
