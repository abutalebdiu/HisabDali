<?php

// M81.02 Who may take bookings. Added by hand (batch 22). Loaded by routes/admin.php inside its group: /admin/service_providers,
// route names admin.service_providers.*.

use App\Modules\ServiceProviders\Controllers\AdminProviderController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_providers')->name('service_providers.')->controller(AdminProviderController::class)->group(function () {
    Route::middleware('permission:admin.service_provider.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{provider}', 'show')->name('show')->whereUuid('provider');
    });
    Route::post('/{provider}/decide', 'decide')->name('decide')->whereUuid('provider')->middleware('permission:admin.service_provider.decide');
});
