<?php

/*
 * M23.02 Report pages of the core reports (inside the panel group: URL
 * /panel/reports/..., names panel.reports.*). Added by hand. The hub
 * panel.reports.index belongs to the Reports module (M23.06).
 * The route key gives the first gate; the registry entry (ReportAccess)
 * checks the module switch and the same key again.
 */

use App\Modules\CoreReports\Controllers\DuesReportController;
use App\Modules\CoreReports\Controllers\ExpenseReportController;
use App\Modules\CoreReports\Controllers\LedgerReportController;
use App\Modules\CoreReports\Controllers\SalesReportController;
use App\Modules\CoreReports\Controllers\StockReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('/sales', [SalesReportController::class, 'index'])->name('sales')->middleware('permission:core.report.sales.view');
    Route::get('/expense', [ExpenseReportController::class, 'index'])->name('expense')->middleware('permission:core.report.expense.view');
    Route::get('/stock', [StockReportController::class, 'index'])->name('stock')->middleware('permission:core.report.stock.view');
    Route::get('/dues', [DuesReportController::class, 'index'])->name('dues')->middleware('permission:core.ledger.dues.view');
    Route::get('/trial-balance', [LedgerReportController::class, 'trialBalance'])->name('trial_balance')->middleware('permission:core.ledger.ledger.view');
    Route::get('/account-statement', [LedgerReportController::class, 'statement'])->name('account_statement')->middleware('permission:core.ledger.ledger.view');
});
