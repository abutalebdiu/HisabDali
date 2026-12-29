<?php

// M73.06 Fees by class of a school (/panel/school_report) and by batch of a coaching centre (/panel/coaching_report): one page, the house is a
// default of each route. Loaded by routes/panel.php inside its group. Added by hand (batch 43).

use App\Modules\EduReports\Controllers\EduReportController;
use App\Modules\EduStudents\Support\Houses;
use Illuminate\Support\Facades\Route;

foreach (Houses::keys() as $house) {
    Route::get($house.'_report', EduReportController::class)->name($house.'_report.index')
        ->middleware(['module:'.Houses::get($house)['module'], 'permission:'.Houses::key($house, 'report.view')])->defaults('house', $house);
}
