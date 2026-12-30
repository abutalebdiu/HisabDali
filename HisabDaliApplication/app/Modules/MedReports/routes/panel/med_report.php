<?php

// M83 Sales, profit and stock losses of a pharmacy: /panel/med_report, names panel.med_report.*. Loaded by routes/panel.php inside its
// group. Only while M83 is on. Added by hand (batch 46).

use App\Modules\MedReports\Controllers\MedReportController;
use Illuminate\Support\Facades\Route;

Route::get('med_report', [MedReportController::class, 'index'])->name('med_report.index')->middleware(['module:M83', 'permission:commerce.pharmacy.report.view']);

// The list of reports names each page once: the accounts with companies are those of CompanyDues, reached from here.
Route::get('med_report/companies', fn () => redirect()->route('panel.company_dues.index'))->name('med_report.companies')->middleware(['module:M83', 'permission:commerce.pharmacy.company.view']);
