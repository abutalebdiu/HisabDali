<?php

// M42.02 Appointments and queue of a salon (/panel/appointments). Added by hand (batch 26). Loaded by routes/panel.php inside its group.
// Only while M42 is on for the business.

use App\Modules\Appointments\Controllers\AppointmentController;
use App\Modules\Appointments\Controllers\DayPageController;
use App\Modules\Appointments\Controllers\VisitStepController;
use App\Modules\Appointments\Requests\StepRequest;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M42', 'permission:service.salon.appointment.view'])->prefix('appointments')->name('appointments.')->group(function () {
    Route::get('/', [AppointmentController::class, 'index'])->name('index');
    Route::get('/screen', [DayPageController::class, 'screen'])->name('screen');
    Route::get('/print', [DayPageController::class, 'print'])->name('print');
    Route::get('/report', [DayPageController::class, 'report'])->name('report');
    Route::get('/clashes', [DayPageController::class, 'clashes'])->name('clashes');
    Route::get('/{appointment}', [AppointmentController::class, 'show'])->name('show')->whereUuid('appointment');

    Route::middleware('permission:service.salon.appointment.manage')->group(function () {
        Route::get('/create', [AppointmentController::class, 'create'])->name('create');
        Route::post('/', [AppointmentController::class, 'store'])->name('store');
        Route::post('/walk_in', [AppointmentController::class, 'walkIn'])->name('walk_in');
        Route::get('/{appointment}/edit', [AppointmentController::class, 'edit'])->name('edit')->whereUuid('appointment');
        Route::put('/{appointment}', [AppointmentController::class, 'update'])->name('update')->whereUuid('appointment');
        Route::post('/{appointment}/{step}', VisitStepController::class)->name('step')->whereUuid('appointment')->whereIn('step', StepRequest::STEPS);
    });
});
