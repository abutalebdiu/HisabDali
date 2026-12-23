<?php

// M80.12 Orders of packages of ads. Added by hand (batch 22). Loaded by routes/admin.php (Modules::routeFiles) inside its group:
// URL /admin/ad_package_orders, route names admin.ad_package_orders.*.

use App\Modules\AdPackages\Controllers\AdPackageOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('ad_package_orders')->name('ad_package_orders.')->controller(AdPackageOrderController::class)->whereUuid('order')->group(function () {
    Route::middleware('permission:admin.ad_order.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{order}', 'show')->name('show');
    });
    Route::middleware('permission:admin.ad_order.update')->group(function () {
        Route::patch('/{order}/approve', 'approve')->name('approve');
        Route::patch('/{order}/reject', 'reject')->name('reject');
        Route::patch('/{order}/revoke', 'revoke')->name('revoke');
        Route::patch('/{order}/give-back', 'giveBack')->name('give_back');
        Route::patch('/{order}/waive', 'waive')->name('waive');
        Route::patch('/{order}/words', 'words')->name('words');
    });
});
