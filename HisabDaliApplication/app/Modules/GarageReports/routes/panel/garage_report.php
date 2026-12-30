<?php

// M84.03 Income and profit of a garage (/panel/garage_report). Added by hand (batch 47). Loaded by routes/panel.php inside its group. Only while M84 is on.

use App\Modules\GarageReports\Controllers\GarageReportController;
use Illuminate\Support\Facades\Route;

Route::get('/garage_report', [GarageReportController::class, 'index'])->name('garage_report.index')->middleware(['module:M84', 'permission:service.garage.report.view']);
