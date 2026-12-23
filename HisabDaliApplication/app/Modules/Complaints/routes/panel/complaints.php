<?php

// M20.01 Complaints about the seller's online orders. Added by hand (batch 15). Loaded by routes/panel.php inside its group:
// URL /panel/complaints, route names panel.complaints.*; whoever works with orders reads and answers them; needs M15 on. Batch 23 (M81.15):
// also whoever works with service bookings, where M81 is on; ComplaintDoor asks for the module and the permission of either.

use App\Modules\Complaints\Controllers\SellerComplaintController;
use App\Modules\Complaints\Middleware\ComplaintDoor;
use Illuminate\Support\Facades\Route;

Route::prefix('complaints')->name('complaints.')->middleware(ComplaintDoor::class.':read')->controller(SellerComplaintController::class)
    ->where(['complaint' => 'CT-[0-9]{2}-[0-9]{6,10}'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{complaint}', 'show')->name('show');
        Route::post('/{complaint}', 'write')->name('write')->middleware([ComplaintDoor::class.':answer', 'throttle:30,1']);
        Route::post('/{complaint}/solved', 'solve')->name('solve')->middleware([ComplaintDoor::class.':answer', 'throttle:30,1']);
        Route::post('/{complaint}/reopen', 'reopen')->name('reopen')->middleware([ComplaintDoor::class.':answer', 'throttle:30,1']);
        Route::get('/{complaint}/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');
    });

// Batch 23 (M81.15): what a provider writes to HisabDali about the buyer of a booking.
Route::post('service_bookings/{number}/complaint', [SellerComplaintController::class, 'storeAboutBuyer'])->name('service_bookings.complaint')
    ->middleware(['module:M81', 'permission:commerce.service.booking.answer', 'throttle:30,1'])->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}']);
