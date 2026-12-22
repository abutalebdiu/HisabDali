<?php

// M15.06 Delivery area, own charges and pickup. Added by hand (batch 12); needs module M15 on (module:M15).
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URL /panel/seller/delivery, route names
// panel.seller_delivery.*, web middleware (session, CSRF, language).

use App\Modules\SellerOrders\Controllers\SellerDeliveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller/delivery')->name('seller_delivery.')->middleware('module:M15')->controller(SellerDeliveryController::class)->group(function () {
    Route::get('/', 'edit')->name('edit')->middleware('permission:commerce.seller.delivery.view');
    Route::put('/', 'update')->name('update')->middleware('permission:commerce.seller.delivery.update');
});
