<?php

// M23.04 RPT-15 Location-wise platform report (PG-D22). Added by hand; read only.
// Loaded by routes/admin.php (Modules::routeFiles) inside its group: URL /admin/location_report, route name
// admin.location_report.index (the registry entry's route_web; AdminMenu key "report"). Export: ?export=csv|xlsx.
// Key admin.report.view for both until admin.report.export exists (SHARED CHANGES).

use App\Modules\LocationReports\Controllers\LocationReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('location_report')->name('location_report.')->group(function () {
    Route::get('/', [LocationReportController::class, 'index'])->name('index')->middleware('permission:admin.report.view');
});
