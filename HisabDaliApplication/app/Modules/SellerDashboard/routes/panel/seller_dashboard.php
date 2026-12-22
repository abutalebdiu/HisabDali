<?php

// M15.07 The seller's dashboard. Added by hand (batch 15); needs module M15 on (module:M15). Loaded by routes/panel.php
// (Modules::routeFiles) inside its group: route names panel.seller_dashboard.*.

use App\Modules\SellerDashboard\Controllers\SellerDashboardController;
use Illuminate\Support\Facades\Route;

Route::controller(SellerDashboardController::class)->prefix('seller/dashboard')->name('seller_dashboard.')->middleware(['module:M15', 'permission:commerce.seller.order.view'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/csv', 'csv')->name('csv');
});
