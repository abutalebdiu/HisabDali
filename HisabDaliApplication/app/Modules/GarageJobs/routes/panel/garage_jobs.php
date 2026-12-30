<?php

// M84.02 Job cards of a garage (/panel/garage_jobs) and the page of the mechanic (/panel/garage_work: no price, no customer). Added by hand (batch 47). Loaded by routes/panel.php inside its group. Only while M84 is on.

use App\Modules\GarageJobs\Controllers\GarageJobController;
use App\Modules\GarageJobs\Controllers\GarageLineController;
use App\Modules\GarageJobs\Controllers\GarageWorkPageController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M84')->whereUuid(['garageJob', 'garageJobLine', 'garageJobProblem'])->group(function () {
    Route::prefix('garage_jobs')->name('garage_jobs.')->group(function () {
        Route::get('/', [GarageJobController::class, 'index'])->name('index')->middleware('permission:service.garage.job.view');

        Route::middleware('permission:service.garage.job.record')->group(function () {
            Route::get('/create', [GarageJobController::class, 'create'])->name('create');
            Route::post('/', [GarageJobController::class, 'store'])->name('store');
            Route::get('/{garageJob}/edit', [GarageJobController::class, 'edit'])->name('edit');
            Route::put('/{garageJob}', [GarageJobController::class, 'update'])->name('update');
            Route::post('/{garageJob}/yes', [GarageJobController::class, 'yes'])->name('yes');
            Route::post('/{garageJob}/no', [GarageJobController::class, 'no'])->name('no');
            Route::post('/{garageJob}/problems', [GarageLineController::class, 'problem'])->name('problem');
            Route::post('/{garageJob}/lines', [GarageLineController::class, 'store'])->name('line');
            Route::put('/lines/{garageJobLine}', [GarageLineController::class, 'update'])->name('line.update');
            Route::post('/lines/{garageJobLine}/drop', [GarageLineController::class, 'drop'])->name('line.drop');
        });

        Route::middleware('permission:service.garage.bill.record')->group(function () {
            Route::post('/{garageJob}/deliver', [GarageJobController::class, 'deliver'])->name('deliver');
            Route::post('/{garageJob}/undeliver', [GarageJobController::class, 'undeliver'])->name('undeliver');
        });

        Route::middleware('permission:service.garage.job.manage')->group(function () {
            Route::get('/settings', [GarageJobController::class, 'settings'])->name('settings');
            Route::put('/settings', [GarageJobController::class, 'saveSettings'])->name('settings.save');
            Route::post('/{garageJob}/cancel', [GarageJobController::class, 'cancel'])->name('cancel');
        });

        Route::middleware('permission:service.garage.job.view')->group(function () {
            Route::get('/{garageJob}', [GarageJobController::class, 'show'])->name('show');
            Route::get('/{garageJob}/slip', [GarageJobController::class, 'slip'])->name('slip');
            Route::get('/{garageJob}/estimate', [GarageJobController::class, 'estimate'])->name('estimate');
        });
    });

    // The steps and "done" are for the office and for the mechanic alike.
    Route::prefix('garage_work')->name('garage_work.')->group(function () {
        Route::get('/', [GarageWorkPageController::class, 'index'])->name('index')->middleware('permission:service.garage.work.record');
        Route::get('/{garageJob}', [GarageWorkPageController::class, 'show'])->name('show')->middleware('permission:service.garage.work.record');

        Route::middleware('permission:service.garage.work.record,service.garage.job.record')->group(function () {
            Route::post('/{garageJob}/step', [GarageWorkPageController::class, 'step'])->name('step');
            Route::post('/{garageJob}/back', [GarageWorkPageController::class, 'back'])->name('back');
            Route::post('/{garageJob}/wait', [GarageWorkPageController::class, 'wait'])->name('wait');
            Route::post('/lines/{garageJobLine}/done', [GarageWorkPageController::class, 'line'])->name('line');
            Route::post('/problems/{garageJobProblem}', [GarageWorkPageController::class, 'problem'])->name('problem');
        });
    });
});
