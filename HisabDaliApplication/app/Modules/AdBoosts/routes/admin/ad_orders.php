<?php

// M80.11 Paid orders of ads. Added by hand (batch 20). Loaded by routes/admin.php (Modules::routeFiles) inside its group:
// URL /admin/ad_orders, route names admin.ad_orders.*.

use App\Modules\AdBoosts\Controllers\AdOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('ad_orders')->name('ad_orders.')->controller(AdOrderController::class)->whereUuid('order')->group(function () {
    Route::middleware('permission:admin.ad_order.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{order}', 'show')->name('show');
    });
    Route::middleware('permission:admin.ad_order.update')->group(function () {
        Route::patch('/{order}/approve', 'approve')->name('approve');
        Route::patch('/{order}/reject', 'reject')->name('reject');
        Route::patch('/{order}/give-back', 'giveBack')->name('give_back');
        Route::patch('/{order}/waive', 'waive')->name('waive');
    });
});
