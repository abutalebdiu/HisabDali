<?php

// M81.10 Papers, skill and time to catch up of a provider. Added by hand (batch 23). Loaded by routes/admin.php inside its group: under
// /admin/service_providers/{provider}, route names admin.service_providers.*. Every opened picture is in the change log.

use App\Modules\ServiceProviders\Controllers\AdminProviderCheckController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_providers/{provider}')->name('service_providers.')->controller(AdminProviderCheckController::class)->middleware('permission:admin.service_provider.check')->whereUuid(['provider', 'paper'])->group(function () {
    Route::get('/papers/{paper}', 'paper')->name('paper');
    Route::post('/papers/{paper}/pass', 'pass')->name('paper_pass');
    Route::post('/papers/{paper}/refuse', 'refuse')->name('paper_refuse');
    Route::post('/skill', 'skill')->name('skill');
    Route::post('/grace', 'grace')->name('grace');
});
