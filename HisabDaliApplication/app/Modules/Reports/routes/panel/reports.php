<?php

// M23.06 Report hub. Added by hand; read only.
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URL /panel/reports, route name panel.reports.index.
// No key of its own: every active member may open the hub; it lists only the reports that member may open
// (FR-M23.06-03), and each report's own route checks its key again (FR-M23.06-06).
// Other modules add their report pages under /panel/reports/... with their own route files.
// The dashboard (M23.03) is App\Modules\Reports\Controllers\DashboardController, wired to panel.home in routes/panel.php.

use App\Modules\Reports\Controllers\ReportHubController;
use Illuminate\Support\Facades\Route;

Route::get('/reports', [ReportHubController::class, 'index'])->name('reports.index');
