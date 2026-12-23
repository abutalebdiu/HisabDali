<?php

// M46.01 Jobs of a printing press (/panel/press_jobs, names panel.press_jobs.*). Added by hand (batch 28). Loaded by routes/panel.php
// inside its group. Only while M46 is on for the business.

use App\Modules\PressJobs\Controllers\PressJobController;
use Illuminate\Support\Facades\Route;

Route::prefix('press_jobs')->name('press_jobs.')->middleware(['module:M46', 'permission:service.press.job.view'])->whereUuid('pressJob')->controller(PressJobController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{pressJob}', 'show')->name('show');
    Route::get('/{pressJob}/card', 'card')->name('card');

    Route::middleware('permission:service.press.job.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
    });

    Route::middleware('permission:service.press.job.manage')->group(function () {
        Route::get('/{pressJob}/edit', 'edit')->name('edit');
        Route::put('/{pressJob}', 'update')->name('update');
        Route::post('/{pressJob}/move', 'move')->name('move');
    });

    // Its money is with the quotation (M12.07).
    Route::post('/{pressJob}/quotation', 'quote')->name('quote')->middleware('permission:service.press.estimate.create');
});
