<?php

use App\Modules\Farm\Controllers\FarmController;
use App\Modules\Farm\Controllers\LeaseController;
use App\Modules\Farm\Controllers\PlotController;
use Illuminate\Support\Facades\Route;

// M05.01 Farm profile. URL /panel/farm, route names panel.farm.*.
Route::prefix('farm')->name('farm.')->group(function () {
    Route::get('/', [FarmController::class, 'show'])->name('show')->middleware('permission:agri.farm.farm.view');
    Route::get('/edit', [FarmController::class, 'edit'])->name('edit')->middleware('permission:agri.farm.farm.update');
    Route::put('/', [FarmController::class, 'update'])->name('update')->middleware('permission:agri.farm.farm.update');
});

// M05.02–M05.04 Plots (assets of type land). URL /panel/plots, route names panel.plots.*.
// M05.03 lease rent: /panel/plots/{plot}/lease..., route names panel.plots.lease.*.
Route::prefix('plots')->name('plots.')->group(function () {
    Route::get('/', [PlotController::class, 'index'])->name('index')->middleware('permission:agri.farm.plot.view');
    Route::get('/create', [PlotController::class, 'create'])->name('create')->middleware('permission:agri.farm.plot.create');
    Route::post('/', [PlotController::class, 'store'])->name('store')->middleware('permission:agri.farm.plot.create');
    Route::get('/export', [PlotController::class, 'export'])->name('export')->middleware(['permission:agri.farm.plot.export', 'throttle:10,1']);
    Route::post('/recompute', [PlotController::class, 'recomputeAll'])->name('recompute_all')->middleware('permission:agri.farm.plot.update');
    Route::get('/{plot}', [PlotController::class, 'show'])->name('show')->middleware('permission:agri.farm.plot.view');
    Route::get('/{plot}/edit', [PlotController::class, 'edit'])->name('edit')->middleware('permission:agri.farm.plot.update');
    Route::put('/{plot}', [PlotController::class, 'update'])->name('update')->middleware('permission:agri.farm.plot.update');
    Route::post('/{plot}/status', [PlotController::class, 'status'])->name('status')->middleware('permission:agri.farm.plot.update');
    Route::post('/{plot}/restore', [PlotController::class, 'restore'])->name('restore')->middleware('permission:agri.farm.plot.update');
    Route::post('/{plot}/recompute', [PlotController::class, 'recompute'])->name('recompute')->middleware('permission:agri.farm.plot.update');
    Route::post('/{plot}/papers', [PlotController::class, 'papers'])->name('papers')->middleware('permission:agri.farm.plot.update');
    Route::delete('/{plot}', [PlotController::class, 'destroy'])->name('destroy')->middleware('permission:agri.farm.plot.delete');

    Route::get('/{plot}/lease', [LeaseController::class, 'edit'])->name('lease.edit')->middleware('permission:agri.farm.lease.view');
    Route::put('/{plot}/lease', [LeaseController::class, 'update'])->name('lease.update')->middleware('permission:agri.farm.lease.view');
    Route::get('/{plot}/lease/renew', [LeaseController::class, 'renewForm'])->name('lease.renew_form')->middleware('permission:agri.farm.lease.update');
    Route::post('/{plot}/lease/renew', [LeaseController::class, 'renew'])->name('lease.renew')->middleware('permission:agri.farm.lease.update');
    Route::post('/{plot}/lease/return', [LeaseController::class, 'returned'])->name('lease.return')->middleware('permission:agri.farm.lease.update');
});
