<?php

// M22.04 SMS to buyers from the seller's own bought SMS. Added by hand (batch 15); needs module M15 on (module:M15).
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: route names panel.seller_messages.*.

use App\Modules\OrderMessages\Controllers\SellerMessageController;
use Illuminate\Support\Facades\Route;

Route::controller(SellerMessageController::class)->name('seller_messages.')->middleware('module:M15')->group(function () {
    Route::get('/seller/messages', 'edit')->name('edit')->middleware('permission:commerce.seller.order.view');
    Route::put('/seller/messages', 'update')->name('update')->middleware('permission:commerce.seller.delivery.update');
});
