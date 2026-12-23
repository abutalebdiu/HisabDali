<?php

// M39.04 Trips of trucks and buses (/panel/trips): loads, fares, costs of the road, money of customers, profit.
// Added by hand (batch 24). Loaded by routes/panel.php inside its group. Only while M39 is on for the business.

use App\Modules\Trips\Controllers\TripController;
use App\Modules\Trips\Controllers\TripCustomerController;
use App\Modules\Trips\Controllers\TripLoadController;
use App\Modules\Trips\Controllers\TripMoneyController;
use App\Modules\Trips\Controllers\TripReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('trips')->name('trips.')->middleware(['module:M39', 'permission:transport.trip.trip.view'])->group(function () {
    Route::get('/', [TripController::class, 'index'])->name('index');
    Route::get('/report', [TripReportController::class, 'index'])->name('report');
    Route::get('/customers', [TripCustomerController::class, 'index'])->name('customers');
    Route::get('/customers/{party}', [TripCustomerController::class, 'show'])->name('customer')->whereUuid('party');
    Route::get('/customers/{party}/bill', [TripCustomerController::class, 'bill'])->name('bill')->whereUuid('party');
    // The ticks of the page, as an address that can be opened again.
    Route::post('/customers/{party}/bill', [TripCustomerController::class, 'pick'])->name('bill.pick')->whereUuid('party');
    Route::get('/{trip}', [TripController::class, 'show'])->name('show')->whereUuid('trip');
    Route::get('/{trip}/loads/{load}/challan', [TripLoadController::class, 'challan'])->name('loads.challan')->whereUuid(['trip', 'load']);

    Route::middleware('permission:transport.trip.trip.manage')->group(function () {
        Route::get('/create', [TripController::class, 'create'])->name('create');
        Route::post('/', [TripController::class, 'store'])->name('store');
        Route::get('/{trip}/edit', [TripController::class, 'edit'])->name('edit')->whereUuid('trip');
        Route::put('/{trip}', [TripController::class, 'update'])->name('update')->whereUuid('trip');
        Route::post('/{trip}/start', [TripController::class, 'start'])->name('start')->whereUuid('trip');
        Route::post('/{trip}/finish', [TripController::class, 'finish'])->name('finish')->whereUuid('trip');
        Route::post('/{trip}/reopen', [TripController::class, 'reopen'])->name('reopen')->whereUuid('trip');
        Route::post('/{trip}/cancel', [TripController::class, 'cancel'])->name('cancel')->whereUuid('trip');
        Route::post('/{trip}/loads', [TripLoadController::class, 'store'])->name('loads.store')->whereUuid('trip');
        Route::get('/{trip}/loads/{load}/edit', [TripLoadController::class, 'edit'])->name('loads.edit')->whereUuid(['trip', 'load']);
        Route::put('/{trip}/loads/{load}', [TripLoadController::class, 'update'])->name('loads.update')->whereUuid(['trip', 'load']);
        Route::delete('/{trip}/loads/{load}', [TripLoadController::class, 'destroy'])->name('loads.destroy')->whereUuid(['trip', 'load']);
        Route::post('/{trip}/loads/{load}/freight', [TripLoadController::class, 'freight'])->name('loads.freight')->whereUuid(['trip', 'load']);
    });

    Route::middleware('permission:transport.trip.money.take')->controller(TripMoneyController::class)->group(function () {
        Route::post('/{trip}/loads/{load}/receive', 'receive')->name('loads.receive')->whereUuid(['trip', 'load']);
        Route::post('/{trip}/loads/{load}/refund', 'refund')->name('loads.refund')->whereUuid(['trip', 'load']);
        Route::post('/{trip}/fares', 'fare')->name('fares')->whereUuid('trip');
        Route::post('/{trip}/costs', 'costs')->name('costs')->whereUuid('trip');
        Route::post('/{trip}/road', 'road')->name('road')->whereUuid('trip');
        Route::post('/{trip}/settle', 'settle')->name('settle')->whereUuid('trip');
        Route::post('/customers/{party}/money', [TripCustomerController::class, 'take'])->name('take')->whereUuid('party');
    });

    // Less income, or something taken back.
    Route::middleware('permission:transport.trip.money.reverse')->controller(TripMoneyController::class)->group(function () {
        Route::post('/{trip}/loads/{load}/reduce', 'reduce')->name('loads.reduce')->whereUuid(['trip', 'load']);
        Route::post('/{trip}/vouchers/{voucher}/reverse', 'reverse')->name('reverse')->whereUuid(['trip', 'voucher']);
    });
});
