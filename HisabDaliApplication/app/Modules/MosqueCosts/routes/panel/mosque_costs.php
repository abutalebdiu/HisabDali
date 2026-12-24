<?php

// M48.04 Costs of a mosque, its building and repair (/panel/mosque_costs, names panel.mosque_costs.*). Added by hand (batch 30).
// Loaded by routes/panel.php inside its group. Only while M48 is on for the business.

use App\Modules\MosqueCosts\Controllers\MosqueCostController;
use App\Modules\MosqueCosts\Controllers\MosqueProjectController;
use Illuminate\Support\Facades\Route;

Route::prefix('mosque_costs')->name('mosque_costs.')->middleware(['module:M48', 'permission:community.mosque.cost.view'])->whereUuid(['project', 'voucher'])->group(function () {
    Route::controller(MosqueCostController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create')->middleware('permission:community.mosque.cost.record');
        Route::post('/', 'store')->name('store')->middleware('permission:community.mosque.cost.record');
        Route::post('/{voucher}/undo', 'undo')->name('undo')->middleware('permission:community.mosque.cost.manage');
    });

    Route::prefix('projects')->name('projects.')->controller(MosqueProjectController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{project}', 'show')->name('show');
        Route::get('/{project}/print', 'paper')->name('print');

        Route::middleware('permission:community.mosque.cost.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{project}/edit', 'edit')->name('edit');
            Route::put('/{project}', 'update')->name('update');
            Route::post('/{project}/move', 'move')->name('move');
        });
    });
});
