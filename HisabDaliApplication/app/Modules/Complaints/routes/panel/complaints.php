<?php

// M20.01 Complaints about the seller's online orders. Added by hand (batch 15). Loaded by routes/panel.php inside its group:
// URL /panel/complaints, route names panel.complaints.*; whoever works with orders reads and answers them; needs M15 on.

use App\Modules\Complaints\Controllers\SellerComplaintController;
use Illuminate\Support\Facades\Route;

Route::prefix('complaints')->name('complaints.')->middleware(['module:M15', 'permission:commerce.seller.order.view'])->controller(SellerComplaintController::class)
    ->where(['complaint' => 'CT-[0-9]{2}-[0-9]{6,10}'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{complaint}', 'show')->name('show');
        Route::post('/{complaint}', 'write')->name('write')->middleware(['permission:commerce.seller.order.update', 'throttle:30,1']);
        Route::get('/{complaint}/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');
    });
