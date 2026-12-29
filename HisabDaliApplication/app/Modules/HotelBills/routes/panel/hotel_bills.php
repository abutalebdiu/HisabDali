<?php

// M69.04 Bills of guests (/panel/hotel_bills). Added by hand (batch 41). Loaded by routes/panel.php inside its group. Only while M69 is on for the business.

use App\Modules\HotelBills\Controllers\HotelBillController;
use Illuminate\Support\Facades\Route;

Route::prefix('hotel_bills')->name('hotel_bills.')->middleware('module:M69')->whereUuid(['hotelStay', 'voucher'])->group(function () {
    // The kitchen writes on a room without seeing what the guest owes.
    Route::middleware('permission:service.hotel.bill.record')->group(function () {
        Route::get('/room', [HotelBillController::class, 'room'])->name('room');
        Route::post('/{hotelStay}/charge', [HotelBillController::class, 'charge'])->name('charge');
    });

    Route::middleware('permission:service.hotel.bill.view')->group(function () {
        Route::get('/', [HotelBillController::class, 'index'])->name('index');
        Route::get('/report', [HotelBillController::class, 'report'])->name('report');
        Route::get('/{hotelStay}/paper', [HotelBillController::class, 'paper'])->name('paper');

        Route::middleware('permission:service.hotel.bill.record')->group(function () {
            Route::post('/{hotelStay}/pay', [HotelBillController::class, 'pay'])->name('pay');
            Route::post('/{hotelStay}/nights', [HotelBillController::class, 'nights'])->name('nights');
            Route::get('/{hotelStay}/checkout', [HotelBillController::class, 'checkOutForm'])->name('checkout');
            Route::post('/{hotelStay}/checkout', [HotelBillController::class, 'checkOut'])->name('checkout.save');
        });

        Route::middleware('permission:service.hotel.bill.manage')->group(function () {
            Route::get('/rules', [HotelBillController::class, 'rules'])->name('rules');
            Route::put('/rules', [HotelBillController::class, 'saveRules'])->name('rules.save');
            Route::post('/{hotelStay}/charges/{voucher}/back', [HotelBillController::class, 'uncharge'])->name('uncharge');
            Route::post('/{hotelStay}/back_in', [HotelBillController::class, 'undoCheckOut'])->name('back_in');
            Route::get('/{hotelStay}/cancel', [HotelBillController::class, 'cancelForm'])->name('cancel');
            Route::post('/{hotelStay}/cancel', [HotelBillController::class, 'cancel'])->name('cancel.save');
            Route::post('/{hotelStay}/settle', [HotelBillController::class, 'settle'])->name('settle');
        });
    });
});
