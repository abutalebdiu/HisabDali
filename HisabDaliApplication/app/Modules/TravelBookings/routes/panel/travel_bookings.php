<?php

// M44.03 Bookings, instalments and money of a travel agency (/panel/travel_bookings, /panel/travel_payments). Added by hand (batch 27).
// Loaded by routes/panel.php inside its group. Only while M44 is on for the business.

use App\Modules\TravelBookings\Controllers\BookingController;
use App\Modules\TravelBookings\Controllers\BookingMoneyController;
use App\Modules\TravelBookings\Controllers\BookingReportController;
use App\Modules\TravelBookings\Controllers\BookingSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M44', 'permission:service.travel.booking.view'])->group(function () {
    Route::get('travel_payments', [BookingReportController::class, 'payments'])->name('travel_payments.index');

    Route::prefix('travel_bookings')->name('travel_bookings.')->group(function () {
        Route::get('/', [BookingController::class, 'index'])->name('index');
        Route::get('/report/groups', [BookingReportController::class, 'groups'])->name('report.groups');
        Route::get('/report/months', [BookingReportController::class, 'months'])->name('report.months');
        Route::get('/{booking}', [BookingController::class, 'show'])->name('show')->whereUuid('booking');
        Route::get('/{booking}/form', [BookingController::class, 'paper'])->name('form')->whereUuid('booking');
        Route::get('/{booking}/receipt/{voucher}', [BookingMoneyController::class, 'receipt'])->name('receipt')->whereUuid(['booking', 'voucher']);

        Route::middleware('permission:service.travel.package.manage')->controller(BookingSettingsController::class)->group(function () {
            Route::get('/settings', 'edit')->name('settings');
            Route::put('/settings', 'update')->name('settings.save');
        });

        Route::middleware('permission:service.travel.booking.manage')->controller(BookingController::class)->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{booking}/edit', 'edit')->name('edit')->whereUuid('booking');
            // First what it would make of the booking, then the change itself.
            Route::post('/{booking}/review', 'review')->name('review')->whereUuid('booking');
            Route::put('/{booking}', 'update')->name('update')->whereUuid('booking');
            Route::post('/{booking}/who', 'who')->name('who')->whereUuid('booking');
            Route::post('/{booking}/seat', 'seat')->name('seat')->whereUuid('booking');
            Route::get('/{booking}/dues', 'dues')->name('dues')->whereUuid('booking');
            Route::post('/{booking}/dues', 'saveDues')->name('dues.save')->whereUuid('booking');
        });

        Route::post('/{booking}/cancel', [BookingController::class, 'cancel'])->name('cancel')->whereUuid('booking')->middleware('permission:service.travel.booking.cancel');
        Route::post('/{booking}/receive', [BookingMoneyController::class, 'receive'])->name('receive')->whereUuid('booking')->middleware('permission:service.travel.money.receive');

        Route::middleware('permission:service.travel.money.manage')->controller(BookingMoneyController::class)->group(function () {
            Route::post('/{booking}/back', 'back')->name('back')->whereUuid('booking');
            Route::post('/{booking}/vouchers/{voucher}/reverse', 'reverse')->name('reverse')->whereUuid(['booking', 'voucher']);
            Route::post('/groups/{group}/income', 'income')->name('income')->whereUuid('group');
        });
    });
});
