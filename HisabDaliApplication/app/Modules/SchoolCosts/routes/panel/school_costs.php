<?php

// M73.05 Costs of a school or madrasa (/panel/school_costs, names panel.school_costs.*). Loaded by routes/panel.php inside its group.
// Only while M73 is on. Added by hand (batch 43).

use App\Modules\SchoolCosts\Controllers\SchoolCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('school_costs')->name('school_costs.')->middleware('module:M73')->controller(SchoolCostController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:education.school.cost.view');
    Route::get('/report', 'report')->name('report')->middleware('permission:education.school.cost.view');

    Route::middleware('permission:education.school.cost.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{voucher}/undo', 'undo')->name('undo')->whereUuid('voucher');
    });
});
