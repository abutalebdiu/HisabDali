<?php

// M42.05 Cosmetics out of the stock used on customers. Added by hand (batch 26). Loaded by routes/panel.php inside its
// group: /panel/salon_supplies, names panel.salon_supplies.*. Only while M42 is on for the business. What a service takes
// and how it is written (ask, by itself, off) is for those who set services.

use App\Modules\SalonSupplies\Controllers\SupplyController;
use Illuminate\Support\Facades\Route;

Route::prefix('salon_supplies')->name('salon_supplies.')->middleware(['module:M42', 'permission:service.salon.supply.view'])->controller(SupplyController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/services', 'services')->name('services');
    Route::get('/report', 'report')->name('report');

    Route::middleware('permission:service.salon.supply.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{use}/confirm', 'confirm')->name('confirm')->whereUuid('use');
        Route::post('/{use}/skip', 'skip')->name('skip')->whereUuid('use');
        Route::post('/{use}/undo', 'undo')->name('undo')->whereUuid('use');
    });

    Route::middleware('permission:service.salon.service.manage')->group(function () {
        Route::put('/mode', 'mode')->name('mode');
        Route::get('/services/{salon_service}/edit', 'edit')->name('services.edit')->whereUuid('salon_service');
        Route::put('/services/{salon_service}', 'save')->name('services.save')->whereUuid('salon_service');
    });

    Route::get('/{use}', 'show')->name('show')->whereUuid('use');
});
