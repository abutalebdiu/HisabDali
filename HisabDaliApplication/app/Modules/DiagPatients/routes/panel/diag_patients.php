<?php

// M77.02 The patient on the form of a bill: the two buttons of diag_patients::partials.choose (/panel/diag_patients/pick and /quick). The pages of the
// patients themselves are those of a chamber (ChamberPatients/routes/panel/chamber_patients.php, a loop over houses). What was typed never stands
// readable in the session (SealsNames; the pages of the bills that show the form have it too). Loaded by routes/panel.php inside its group. Added
// by hand (batch 45).

use App\Modules\DiagPatients\Controllers\BillPatientController;
use App\Modules\EduStudents\Middleware\SealsNames;
use Illuminate\Support\Facades\Route;

Route::prefix('diag_patients')->name('diag_patients.')->middleware(['module:M77', 'permission:health.diagnostic.patient.view', SealsNames::class])->controller(BillPatientController::class)->group(function () {
    Route::post('/pick', 'pick')->defaults('house', 'diagnostic')->name('pick');
    Route::post('/quick', 'quick')->defaults('house', 'diagnostic')->middleware('permission:health.diagnostic.patient.manage')->name('quick');
});
