<?php

// M81.13 Sums for buyers, decided on a complaint about a service. Added by hand (batch 24). Loaded by routes/admin.php inside its group: URL
// /admin/service_compensations, route names admin.service_compensations.*.

use App\Modules\ServiceWarranty\Controllers\CompensationController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_compensations')->name('service_compensations.')->controller(CompensationController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.complaint.view');
    Route::middleware('permission:admin.complaint.answer')->group(function () {
        Route::post('/{complaint}', 'decide')->name('decide')->where('complaint', 'CT-[0-9]{2}-[0-9]{6,10}');
        Route::post('/{compensation}/paid', 'paid')->name('paid')->whereUuid('compensation');
        Route::post('/{compensation}/back', 'takeBack')->name('back')->whereUuid('compensation');
    });
});
