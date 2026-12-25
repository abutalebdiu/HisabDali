<?php

// M56.01 The simple page of the bills of a person (/panel/my_bills, names panel.my_bills.*), over the recurring bills of M13.13. Loaded by
// routes/panel.php inside its group. Only while M56 is on. No crud file: there is no table of its own. Added by hand (batch 34).

use App\Modules\MyBills\Controllers\MyBillController;
use Illuminate\Support\Facades\Route;

Route::prefix('my_bills')->name('my_bills.')->middleware('module:M56')->controller(MyBillController::class)->whereUuid(['bill', 'run'])->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:home.assistant.bill.view');
    // The notice of M13.13 leads here, and it goes to everybody who may see its bills.
    Route::get('/{bill}', 'show')->name('show')->middleware('permission:home.assistant.bill.view,core.ledger.bill.view');

    Route::middleware('permission:home.assistant.bill.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{bill}/edit', 'edit')->name('edit');
        Route::put('/{bill}', 'update')->name('update');
        Route::post('/{bill}/active', 'active')->name('active');
        Route::post('/{bill}/early', 'early')->name('early');
        Route::get('/runs/{run}/pay', 'pay')->name('runs.pay');
        Route::post('/runs/{run}/pay', 'storePayment')->name('runs.pay.store');
        Route::post('/runs/{run}/skip', 'skip')->name('runs.skip');
    });
});
