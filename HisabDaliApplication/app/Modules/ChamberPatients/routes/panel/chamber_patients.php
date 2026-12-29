<?php

// M76.01 Patients of a chamber and their consent (/panel/chamber_patients, names panel.chamber_patients.*). Began with "php artisan hisab:crud
// chamber_patients", then by hand (batch 44): nobody is deleted, his name is taken off. A name typed into the search is posted, never put into
// an address, and what was typed never stands readable in the session (SealsNames of EduStudents). While the gate is shut the pages show
// numbers only, and names can be taken off, nothing else. Batch 45: the same pages for a diagnostic centre (/panel/diag_patients, names
// panel.diag_patients.*); the house is a default of each route, never sent by somebody. Loaded by routes/panel.php inside its group.

use App\Modules\ChamberPatients\Controllers\ChamberPatientController;
use App\Modules\ChamberPatients\Support\PatientHouses;
use App\Modules\EduStudents\Middleware\SealsNames;
use Illuminate\Support\Facades\Route;

foreach (PatientHouses::keys() as $house) {
    $name = substr(PatientHouses::get($house)['route'], strlen('panel.')).'patients';
    $before = count(Route::getRoutes()->getRoutes());

    Route::prefix($name)->name($name.'.')->middleware(['module:'.PatientHouses::get($house)['module'], 'permission:'.PatientHouses::key($house, 'patient.view'), SealsNames::class])->whereUuid('patient')->controller(ChamberPatientController::class)->group(function () use ($house) {
        Route::get('/', 'index')->name('index');
        Route::post('/search', 'search')->name('search');
        Route::get('/consent', 'paper')->name('paper');
        Route::get('/{patient}', 'show')->name('show');

        Route::middleware('permission:'.PatientHouses::key($house, 'patient.manage'))->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{patient}/edit', 'edit')->name('edit');
            Route::put('/{patient}', 'update')->name('update');
            Route::post('/{patient}/consent', 'consent')->name('consent');
            Route::post('/{patient}/wipe', 'wipe')->name('wipe');
            Route::post('/wipe', 'wipeAll')->name('wipe_all');
        });
    });

    foreach (array_slice(Route::getRoutes()->getRoutes(), $before) as $route) {
        $route->defaults('house', $house);
    }
}
