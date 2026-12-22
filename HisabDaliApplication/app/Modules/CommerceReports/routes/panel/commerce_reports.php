<?php

// M23.05 A seller's reports of online selling. Added by hand (batch 16). Loaded by routes/panel.php inside its group: URL
// /panel/reports/online_*, route names panel.reports.online_*; needs module M15 on. Files: ?export=pdf|xlsx|csv.

use App\Modules\CommerceReports\Controllers\CommissionReportController;
use App\Modules\CommerceReports\Controllers\DoorMoneyReportController;
use App\Modules\CommerceReports\Controllers\OrderReportController;
use App\Modules\CommerceReports\Controllers\SettlementReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')->middleware('module:M15')->group(function () {
    Route::get('/online_orders', [OrderReportController::class, 'index'])->name('online_orders')->middleware('permission:commerce.seller.order.view');
    Route::get('/online_commission', [CommissionReportController::class, 'index'])->name('online_commission')->middleware('permission:commerce.seller.dues.view');
    Route::get('/online_settlement', [SettlementReportController::class, 'index'])->name('online_settlement')->middleware('permission:commerce.seller.dues.view');
    Route::get('/online_door_money', [DoorMoneyReportController::class, 'index'])->name('online_door_money')->middleware('permission:commerce.seller.order.view');
});
