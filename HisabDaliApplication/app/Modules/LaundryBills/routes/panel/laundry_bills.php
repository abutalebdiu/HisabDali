<?php

// M43.05 Bills, advances and dues of a laundry (/panel/laundry_bills). Added by hand (batch 27). Loaded by routes/panel.php inside its
// group: names panel.laundry_bills.*. Only while M43 is on for the business; the sale itself is the POS's (M14).
//
//   route('panel.laundry_bills.create', ['order' => $order])                 the bill of an order, or its due money when it has one
//   route('panel.laundry_bills.create', ['order' => $order, 'advance' => 1]) money before the bill

use App\Modules\LaundryBills\Controllers\LaundryBillController;
use App\Modules\LaundryBills\Controllers\LaundryDuesController;
use Illuminate\Support\Facades\Route;

Route::prefix('laundry_bills')->name('laundry_bills.')->middleware(['module:M43', 'permission:service.laundry.bill.view'])->group(function () {
    Route::get('/', [LaundryBillController::class, 'index'])->name('index');
    Route::get('/waiting', [LaundryDuesController::class, 'waiting'])->name('waiting');
    Route::get('/dues', [LaundryDuesController::class, 'dues'])->name('dues')->middleware('permission:core.ledger.dues.view');
    Route::get('/advances', [LaundryDuesController::class, 'advances'])->name('advances');

    Route::middleware('permission:service.laundry.bill.create')->group(function () {
        Route::get('/create', [LaundryBillController::class, 'create'])->name('create');
        Route::post('/order/{order}', [LaundryBillController::class, 'store'])->name('store')->whereUuid('order');
        Route::post('/order/{order}/advance', [LaundryBillController::class, 'advance'])->name('advance')->whereUuid('order');
    });

    Route::post('/order/{order}/back', [LaundryDuesController::class, 'back'])->name('back')->whereUuid('order')->middleware('permission:core.sales.collection.reverse');
    Route::get('/{laundry_bill}', [LaundryBillController::class, 'show'])->name('show')->whereUuid('laundry_bill');
    Route::get('/{laundry_bill}/receipt', [LaundryBillController::class, 'receipt'])->name('receipt')->whereUuid('laundry_bill');
    Route::post('/{laundry_bill}/reverse', [LaundryBillController::class, 'reverse'])->name('reverse')->whereUuid('laundry_bill')->middleware('permission:core.sales.sale.reverse');
});
