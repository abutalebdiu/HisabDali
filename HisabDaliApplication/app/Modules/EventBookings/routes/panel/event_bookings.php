<?php

// M68.01 Calendar and bookings of events (/panel/event_bookings). Added by hand (batch 40). Loaded by routes/panel.php inside its group. Only while M68 is on for the business.

use App\Modules\EventBookings\Controllers\EventBookingController;
use Illuminate\Support\Facades\Route;

Route::prefix('event_bookings')->name('event_bookings.')->middleware(['module:M68', 'permission:service.events.booking.view'])->whereUuid('eventBooking')->group(function () {
    Route::get('/', [EventBookingController::class, 'index'])->name('index');
    Route::get('/list', [EventBookingController::class, 'list'])->name('list');
    Route::get('/{eventBooking}', [EventBookingController::class, 'show'])->name('show');
    Route::get('/{eventBooking}/kitchen', [EventBookingController::class, 'kitchen'])->name('kitchen');
    Route::get('/{eventBooking}/sheet', [EventBookingController::class, 'sheet'])->name('sheet')->middleware('permission:service.events.money.view');

    Route::middleware('permission:service.events.booking.manage')->group(function () {
        Route::get('/create', [EventBookingController::class, 'create'])->name('create');
        Route::post('/', [EventBookingController::class, 'store'])->name('store');
        Route::get('/settings', [EventBookingController::class, 'settings'])->name('settings');
        Route::put('/settings', [EventBookingController::class, 'saveSettings'])->name('settings.save');
        Route::post('/settings/shut', [EventBookingController::class, 'shut'])->name('shut');
        Route::get('/{eventBooking}/edit', [EventBookingController::class, 'edit'])->name('edit');
        Route::put('/{eventBooking}', [EventBookingController::class, 'update'])->name('update');
        Route::post('/{eventBooking}/book', [EventBookingController::class, 'book'])->name('book');
        Route::post('/{eventBooking}/release', [EventBookingController::class, 'release'])->name('release');
    });
});
