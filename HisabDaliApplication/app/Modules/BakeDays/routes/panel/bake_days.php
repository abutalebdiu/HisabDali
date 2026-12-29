<?php

// M67.02 The end of the day of a bakery (/panel/bake_days, panel.bake_days.*): what is left, waste, shelf life, labels, the report.
// Loaded by routes/panel.php inside its group. Only while M67 is on. Added by hand (batch 40).

use App\Modules\BakeDays\Controllers\BakeDayController;
use App\Modules\BakeDays\Controllers\BakeShelfController;
use Illuminate\Support\Facades\Route;

Route::prefix('bake_days')->name('bake_days.')->middleware(['module:M67', 'permission:commerce.bakery.batch.view'])->whereUuid('item')->group(function () {
    Route::get('/', [BakeDayController::class, 'index'])->name('index');
    Route::post('/', [BakeDayController::class, 'store'])->name('store')->middleware('permission:commerce.bakery.batch.record');
    Route::get('/waste', [BakeDayController::class, 'waste'])->name('waste');
    Route::get('/report', [BakeDayController::class, 'report'])->name('report');
    Route::get('/print/{what}', [BakeDayController::class, 'paper'])->name('print')->whereIn('what', ['waste', 'report']);
    Route::get('/export/{what}', [BakeDayController::class, 'export'])->name('export')->whereIn('what', ['waste', 'report'])->middleware('permission:core.report.report.export');

    Route::get('/shelf', [BakeShelfController::class, 'index'])->name('shelf');
    Route::get('/label/{item}', [BakeShelfController::class, 'label'])->name('label');
});
