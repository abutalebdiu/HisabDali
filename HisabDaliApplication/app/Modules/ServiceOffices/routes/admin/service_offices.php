<?php

// M81.16 Accounts of offices and institutions (/admin/service_offices, route names admin.service_offices.*). Loaded by routes/admin.php inside its group. Every opened paper is in the change log. Added by hand (batch 48).

use App\Modules\ServiceOffices\Controllers\AdminOfficeController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_offices')->name('service_offices.')->controller(AdminOfficeController::class)->whereUuid('office')->group(function () {
    Route::middleware('permission:admin.service_office.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{office}', 'show')->name('show');
    });
    Route::middleware('permission:admin.service_office.update')->group(function () {
        Route::get('/{office}/paper', 'paper')->name('paper');
        Route::post('/{office}/decide', 'decide')->name('decide');
        Route::post('/{office}/pause', 'pause')->name('pause');
        Route::post('/{office}/resume', 'resume')->name('resume');
    });
});
