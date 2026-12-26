<?php

// M59.03 Weights of a fattening farm (/panel/fat_weights, panel.fat_weights.*). Loaded by routes/panel.php inside its group.
// Only while M59 is on. Added by hand (batch 36).

use App\Modules\FatWeights\Controllers\FatWeightController;
use Illuminate\Support\Facades\Route;

Route::prefix('fat_weights')->name('fat_weights.')->middleware(['module:M59', 'permission:agri.livestock.unit.view'])->controller(FatWeightController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store')->middleware('permission:agri.livestock.record.create');
    Route::get('/tape', 'tape')->name('tape');
    Route::get('/months', 'months')->name('months');
    Route::get('/months/print', 'paper')->name('print');
    Route::get('/months/export', 'export')->name('export')->middleware('permission:core.report.report.export');
    Route::get('/blank', 'blank')->name('blank');
});
