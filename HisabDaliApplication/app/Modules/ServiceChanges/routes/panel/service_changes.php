<?php

// M81.08 The provider answers a buyer that asked for another time, or asks for one. Added by hand (batch 23). Loaded by routes/panel.php inside its
// group: URL /panel/service_bookings/{number}/time, route names panel.service_changes.*; needs M81 on.

use App\Modules\ServiceChanges\Controllers\ProviderMoveController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_bookings/{number}/time')->name('service_changes.')->middleware(['module:M81', 'permission:commerce.service.booking.answer'])->controller(ProviderMoveController::class)->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
    Route::post('/', 'offer')->name('offer');
    Route::post('/{move}/{what}', 'answer')->name('answer')->whereUuid('move')->whereIn('what', ['agree', 'refuse', 'take_back']);
});
