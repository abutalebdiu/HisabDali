<?php

// M43.04 Fetching and bringing clothes (/panel/laundry_trips). Added by hand (batch 27). Loaded by routes/panel.php inside its group.
// Only while M43 is on for the business.

use App\Modules\LaundryTrips\Controllers\LaundryTripController;
use App\Modules\LaundryTrips\Controllers\LaundryTripMoneyController;
use App\Modules\LaundryTrips\Requests\TripStepRequest;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M43', 'permission:service.laundry.trip.view'])->prefix('laundry_trips')->name('laundry_trips.')->group(function () {
    Route::get('/', [LaundryTripController::class, 'index'])->name('index');
    Route::get('/sheet', [LaundryTripController::class, 'sheet'])->name('sheet');
    Route::get('/{trip}', [LaundryTripController::class, 'show'])->name('show')->whereUuid('trip');

    Route::middleware('permission:service.laundry.bill.view')->group(function () {
        Route::get('/money', [LaundryTripMoneyController::class, 'index'])->name('money');
        Route::post('/{trip}/receive', [LaundryTripMoneyController::class, 'receive'])->name('receive')->whereUuid('trip')->middleware('permission:service.laundry.bill.create');
        Route::post('/{trip}/settle', [LaundryTripMoneyController::class, 'settle'])->name('settle')->whereUuid('trip')->middleware('permission:service.laundry.order.manage');
    });

    Route::middleware('permission:service.laundry.trip.manage')->group(function () {
        Route::get('/create', [LaundryTripController::class, 'create'])->name('create');
        Route::post('/', [LaundryTripController::class, 'store'])->name('store');
        Route::post('/sort', [LaundryTripController::class, 'sort'])->name('sort');
        Route::get('/{trip}/edit', [LaundryTripController::class, 'edit'])->name('edit')->whereUuid('trip');
        Route::put('/{trip}', [LaundryTripController::class, 'update'])->name('update')->whereUuid('trip');
        Route::post('/{trip}/{step}', [LaundryTripController::class, 'step'])->name('step')->whereUuid('trip')->whereIn('step', TripStepRequest::STEPS);
    });
});
