<?php

// M61.01 Drying and milling (/panel/mill_runs, panel.mill_runs.*), the report from paddy to rice, and the settings of the mill
// (/panel/mill_settings, panel.mill_settings.*). Loaded by routes/panel.php inside its group. Only while M61 is on.
// Added by hand (batch 37).

use App\Modules\MillRuns\Controllers\MillRunController;
use App\Modules\MillRuns\Controllers\MillSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('mill_runs')->name('mill_runs.')->middleware(['module:M61', 'permission:agri.rice_mill.mill.view'])->controller(MillRunController::class)->whereUuid('run')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/report', 'report')->name('report');
    Route::get('/print/{what}', 'paper')->name('print')->whereIn('what', ['runs', 'report']);
    Route::get('/export/{what}', 'export')->name('export')->whereIn('what', ['runs', 'report'])->middleware('permission:core.report.report.export');

    Route::middleware('permission:agri.rice_mill.mill.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/plan', 'plan')->name('plan');
        Route::post('/{run}/drop', 'drop')->name('drop');
    });

    Route::get('/{run}', 'show')->name('show');
    Route::post('/{run}/undo', 'undo')->name('undo')->middleware('permission:agri.rice_mill.mill.manage');
});

Route::prefix('mill_settings')->name('mill_settings.')->middleware(['module:M61', 'permission:agri.rice_mill.mill.manage'])->controller(MillSettingsController::class)->group(function () {
    Route::get('/', 'edit')->name('edit');
    Route::put('/', 'update')->name('update');
});
