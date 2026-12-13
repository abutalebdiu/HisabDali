<?php

// M13.17 Staff cash: who holds how much, staff advance (SV) and settlement (SS). Added by hand.
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URL /panel/staff_cash, route names
// panel.staff_cash.*, web middleware (session, CSRF, language). Reversal: the voucher page.

use App\Modules\PettyCash\Controllers\StaffCashController;
use Illuminate\Support\Facades\Route;

Route::prefix('staff_cash')->name('staff_cash.')->controller(StaffCashController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:core.ledger.staff.view');
    Route::get('/advance', 'advanceForm')->name('advance')->middleware('permission:core.ledger.staff.advance');
    Route::post('/advance', 'storeAdvance')->name('advance.store')->middleware('permission:core.ledger.staff.advance');
    Route::get('/advances/{advance}/settle', 'settleForm')->name('settle')->whereUuid('advance')->middleware('permission:core.ledger.staff.settle');
    Route::post('/advances/{advance}/settle', 'storeSettlement')->name('settle.store')->whereUuid('advance')->middleware('permission:core.ledger.staff.settle');
});
