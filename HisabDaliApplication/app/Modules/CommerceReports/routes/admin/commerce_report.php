<?php

// M23.05 Online selling of all sellers together. Added by hand (batch 16). Loaded by routes/admin.php inside its group:
// /admin/commerce_report, admin.commerce_report.index. The file: ?export=csv.

use App\Modules\CommerceReports\Controllers\PlatformReportController;
use Illuminate\Support\Facades\Route;

Route::get('/commerce_report', [PlatformReportController::class, 'index'])->name('commerce_report.index')->middleware('permission:admin.commission.view');
