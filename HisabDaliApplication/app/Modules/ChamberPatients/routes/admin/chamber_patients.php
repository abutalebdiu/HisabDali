<?php

// M76.01 May chambers keep the name and mobile of a patient (/admin/chamber_patients). Added by hand (batch 44). Loaded by routes/admin.php inside its group.
// Super, operations and support look; only super writes (admin.chamber_patient.update), and PatientGates asks that again.

use App\Modules\ChamberPatients\Controllers\PatientGateController;
use Illuminate\Support\Facades\Route;

Route::prefix('chamber_patients')->name('chamber_patients.')->controller(PatientGateController::class)->group(function () {
    Route::get('/', 'index')->middleware('permission:admin.chamber_patient.view')->name('index');
    Route::middleware('permission:admin.chamber_patient.update')->group(function () {
        Route::post('/', 'open')->name('open');
        Route::post('/{gate}/shut', 'shut')->whereUuid('gate')->name('shut');
    });
});
