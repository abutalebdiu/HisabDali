<?php

// M23.04 RPT-14 Sales and receivables by area. Loaded by routes/panel.php (Modules::routeFiles) inside its
// group: URL /panel/reports/sales_by_area, route name panel.reports.sales_by_area (the hub
// panel.reports.index belongs to the Reports module). Export: ?export=pdf|xlsx|csv (registry contract).
// Added by hand.

use App\Modules\LocationReports\Controllers\SalesByAreaController;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('sales_by_area', [SalesByAreaController::class, 'index'])->name('sales_by_area')
        ->middleware('permission:core.report.area.view');
});
