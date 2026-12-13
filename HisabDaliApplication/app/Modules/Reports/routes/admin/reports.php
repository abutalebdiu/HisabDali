<?php

// M23.06 Admin: platform reports and the read-only catalogue of reports and cards. Added by hand; read only.
// Loaded by routes/admin.php (Modules::routeFiles) inside its group: URL /admin/reports, route name admin.reports.index,
// web middleware (session, CSRF, language) and admin.access. Admin menu item "report" (admin.report.view).

use App\Modules\Reports\Controllers\PlatformReportController;
use Illuminate\Support\Facades\Route;

Route::get('/reports', [PlatformReportController::class, 'index'])->name('reports.index')->middleware('permission:admin.report.view');
