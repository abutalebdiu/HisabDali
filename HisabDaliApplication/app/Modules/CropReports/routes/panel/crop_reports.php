<?php

// M23.01 Crop cost and yield (RPT-11) and the crop cycle summary sheet (RPT-12). Added by hand; read only.
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URL /panel/reports/..., route names
// panel.reports.crop_results and panel.reports.cycle_summary (the hub panel.reports.index belongs to the
// Reports module). Export: ?export=pdf|xlsx|csv on the report URL (registry contract); the export key and the
// money key are checked in the controller (ReportAccess), the view key here.

use App\Modules\CropReports\Controllers\CropResultsController;
use App\Modules\CropReports\Controllers\CycleSummaryController;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('crop_results', [CropResultsController::class, 'index'])->name('crop_results')
        ->middleware('permission:agri.crop_cycle.cycle.view');
    Route::get('cycle_summary/{cycle}', [CycleSummaryController::class, 'show'])->name('cycle_summary')->whereUuid('cycle')
        ->middleware(['permission:agri.crop_cycle.cycle.view', 'permission:agri.crop_cycle.cycle.export']);
});
