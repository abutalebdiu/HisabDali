<?php

// M76.01 Patients of a chamber and their consent (/panel/chamber_patients, names panel.chamber_patients.*). Began with "php artisan hisab:crud
// chamber_patients", then by hand (batch 44): nobody is deleted, his name is taken off. A name typed into the search is posted, never put into
// an address, and what was typed never stands readable in the session (SealsNames of EduStudents). While the gate is shut the pages show
// numbers only, and names can be taken off, nothing else. Loaded by routes/panel.php inside its group.

use App\Modules\ChamberPatients\Controllers\ChamberPatientController;
use App\Modules\EduStudents\Middleware\SealsNames;
use Illuminate\Support\Facades\Route;

Route::prefix('chamber_patients')->name('chamber_patients.')->middleware(['module:M76', 'permission:health.chamber.patient.view', SealsNames::class])->whereUuid('patient')->controller(ChamberPatientController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/search', 'search')->name('search');
    Route::get('/consent', 'paper')->name('paper');
    Route::get('/{patient}', 'show')->name('show');

    Route::middleware('permission:health.chamber.patient.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{patient}/edit', 'edit')->name('edit');
        Route::put('/{patient}', 'update')->name('update');
        Route::post('/{patient}/consent', 'consent')->name('consent');
        Route::post('/{patient}/wipe', 'wipe')->name('wipe');
        Route::post('/wipe', 'wipeAll')->name('wipe_all');
    });
});
