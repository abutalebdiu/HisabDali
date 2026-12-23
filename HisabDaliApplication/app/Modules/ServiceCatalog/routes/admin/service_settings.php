<?php

// M81.02, M81.03 Where booking is shut, and the rules of booking. Added by hand (batch 22). Loaded by routes/admin.php inside its group:
// URL /admin/service_closed_areas and /admin/settings/services.

use App\Modules\ServiceCatalog\Controllers\ServiceClosedAreaController;
use App\Modules\ServiceCatalog\Controllers\ServiceSettingsController;
use Illuminate\Support\Facades\Route;

Route::controller(ServiceClosedAreaController::class)->prefix('service_closed_areas')->name('service_closed_areas.')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.service.view');
    Route::post('/', 'store')->name('store')->middleware('permission:admin.service.update');
    Route::delete('/{area}', 'destroy')->name('destroy')->whereUuid('area')->middleware('permission:admin.service.update');
});

Route::controller(ServiceSettingsController::class)->prefix('settings/services')->name('services.')->group(function () {
    Route::get('/', 'edit')->name('settings')->middleware('permission:admin.service.view');
    Route::put('/', 'update')->name('settings.save')->middleware('permission:admin.service.update');
});
