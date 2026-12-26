<?php

// M64.03 Deliveries to sites (batch 38, by hand). What is bought, sold or paid with a delivery needs the common key of that too. Loaded by
// routes/panel.php inside its group: URL /panel/site_deliveries.

use App\Modules\SiteDeliveries\Controllers\SiteDeliveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('site_deliveries')->name('site_deliveries.')->middleware('module:M64')->controller(SiteDeliveryController::class)->group(function () {
    Route::middleware('permission:commerce.hardware.delivery.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/report', 'report')->name('report');
        Route::get('/{delivery}', 'show')->name('show')->whereUuid('delivery');
        Route::get('/{delivery}/slip', 'slip')->name('slip')->whereUuid('delivery');
    });

    Route::middleware('permission:commerce.hardware.delivery.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::put('/{delivery}', 'update')->name('update')->whereUuid('delivery');
        Route::post('/{delivery}/leave', 'leave')->name('leave')->whereUuid('delivery');
        Route::post('/{delivery}/arrive', 'arrive')->name('arrive')->whereUuid('delivery');
        Route::post('/{delivery}/cancel', 'cancel')->name('cancel')->whereUuid('delivery');
        Route::post('/{delivery}/hire', 'hire')->name('hire')->whereUuid('delivery')->middleware('permission:core.ledger.expense.create');
        Route::delete('/{delivery}/hire', 'unhire')->name('unhire')->whereUuid('delivery')->middleware('permission:core.ledger.expense.create');

        Route::middleware(['permission:core.purchase.purchase.create', 'permission:core.sales.sale.create'])->group(function () {
            Route::get('/straight', 'straight')->name('straight');
            Route::post('/straight', 'storeStraight')->name('straight.store');
        });
    });
});
