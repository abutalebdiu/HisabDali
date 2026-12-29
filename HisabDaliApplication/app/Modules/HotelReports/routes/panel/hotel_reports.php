<?php

// M69.06 Occupancy and income of rooms (/panel/hotel_reports, name panel.hotel_reports.index). Loaded by routes/panel.php inside its group.
// Only while M69 is on; sums only for who may see bills. Added by hand (batch 41).

use App\Modules\HotelReports\Controllers\HotelReportController;
use Illuminate\Support\Facades\Route;

Route::get('/hotel_reports', [HotelReportController::class, 'index'])->name('hotel_reports.index')->middleware(['module:M69', 'permission:service.hotel.report.view']);
