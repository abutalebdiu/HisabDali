<?php

// M42.03 The bill of a salon. Added by hand (batch 26). Loaded by routes/panel.php inside its group: /panel/salon_bills, names
// panel.salon_bills.*. Only while M42 is on for the business; the sale itself is the POS's (M14, on in every salon).
//
//   route('panel.salon_bills.create', ['visit' => $appointment])   the bill of a visit
//   route('panel.salon_bills.create', ['party' => $party])         a bill for a customer

use App\Modules\SalonBills\Controllers\SalonBillController;
use App\Modules\SalonBills\Controllers\SalonBillStaffController;
use Illuminate\Support\Facades\Route;

Route::prefix('salon_bills')->name('salon_bills.')->middleware(['module:M42', 'permission:service.salon.bill.view'])->group(function () {
    Route::get('/', [SalonBillController::class, 'index'])->name('index');

    Route::middleware('permission:service.salon.bill.create')->group(function () {
        Route::get('/create', [SalonBillController::class, 'create'])->name('create');
        Route::post('/', [SalonBillController::class, 'store'])->name('store');
        // Sold at the plain counter, or a line nobody's name is on.
        Route::get('/staff', [SalonBillStaffController::class, 'index'])->name('staff.index');
        Route::post('/staff/sale/{sale}', [SalonBillStaffController::class, 'adopt'])->name('staff.adopt')->whereUuid('sale');
        Route::post('/staff/line/{line}', [SalonBillStaffController::class, 'line'])->name('staff.line')->whereUuid('line');
    });

    Route::get('/{salon_bill}', [SalonBillController::class, 'show'])->name('show')->whereUuid('salon_bill');
    Route::get('/{salon_bill}/receipt', [SalonBillController::class, 'receipt'])->name('receipt')->whereUuid('salon_bill');
    Route::post('/{salon_bill}/reverse', [SalonBillController::class, 'reverse'])->name('reverse')->whereUuid('salon_bill')->middleware('permission:core.sales.sale.reverse');
});
