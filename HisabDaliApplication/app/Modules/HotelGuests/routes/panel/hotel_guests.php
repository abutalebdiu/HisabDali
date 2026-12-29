<?php

// M69.03 Desk, guest book and identity papers of a hotel. Started by hisab:crud hotel_guests, then by hand (batch 41). Loaded by routes/panel.php inside its group.
// Only while M69 is on for the business. A look at a kept paper needs service.hotel.guest.paper; whether papers are kept at all is asked by PaperGate each time.

use App\Modules\HotelGuests\Controllers\GuestPaperController;
use App\Modules\HotelGuests\Controllers\HotelDeskController;
use App\Modules\HotelGuests\Controllers\HotelGuestController;
use Illuminate\Support\Facades\Route;

Route::prefix('hotel_desk')->name('hotel_desk.')->middleware('module:M69')->whereUuid('stay')->controller(HotelDeskController::class)->group(function () {
    Route::get('/', 'index')->middleware('permission:service.hotel.guest.view')->name('index');
    Route::middleware('permission:service.hotel.guest.manage')->group(function () {
        Route::get('/{stay}/checkin', 'form')->name('form');
        Route::post('/{stay}/checkin', 'checkIn')->name('checkin');
        Route::post('/{stay}/undo', 'undo')->name('undo');
    });
});

Route::prefix('hotel_guests')->name('hotel_guests.')->middleware('module:M69')->whereUuid(['stay', 'hotelGuest'])->group(function () {
    Route::match(['get', 'post'], '/', [HotelGuestController::class, 'index'])->middleware('permission:service.hotel.guest.view')->name('index');

    Route::middleware('permission:service.hotel.guest.manage')->group(function () {
        Route::get('/stay/{stay}/create', [HotelGuestController::class, 'create'])->name('create');
        Route::post('/stay/{stay}', [HotelGuestController::class, 'store'])->name('store');
        Route::get('/{hotelGuest}/edit', [HotelGuestController::class, 'edit'])->name('edit');
        Route::put('/{hotelGuest}', [HotelGuestController::class, 'update'])->name('update');
        Route::delete('/{hotelGuest}', [HotelGuestController::class, 'destroy'])->name('destroy');
        Route::post('/{hotelGuest}/left', [HotelGuestController::class, 'left'])->name('left');
        Route::post('/{hotelGuest}/form_d', [HotelGuestController::class, 'formD'])->name('form_d');
        Route::put('/{hotelGuest}/paper', [GuestPaperController::class, 'update'])->name('paper.update');
    });

    Route::get('/{hotelGuest}/paper', [GuestPaperController::class, 'edit'])->middleware('permission:service.hotel.guest.manage,service.hotel.guest.paper')->name('paper');

    Route::middleware('permission:service.hotel.guest.paper')->group(function () {
        Route::post('/{hotelGuest}/paper/number', [GuestPaperController::class, 'number'])->name('paper.number');
        Route::get('/{hotelGuest}/paper/{picture}', [GuestPaperController::class, 'picture'])->whereIn('picture', ['front', 'back'])->name('paper.picture');
        Route::delete('/{hotelGuest}/paper', [GuestPaperController::class, 'clear'])->name('paper.clear');
    });
});
