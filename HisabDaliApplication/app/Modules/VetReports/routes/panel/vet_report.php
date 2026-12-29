<?php

// M78 Income and costs of a vet clinic, and its visits at farms: /panel/vet_report, names panel.vet_report.*. Loaded by routes/panel.php inside its
// group. Only while M78 is on. Added by hand (batch 45).

use App\Modules\VetReports\Controllers\VetReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('vet_report')->name('vet_report.')->controller(VetReportController::class)->middleware('module:M78')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:health.vet.report.view');
    Route::get('/farm', 'farm')->name('farm')->middleware('permission:health.vet.visit.view');
});
