<?php

// M46.02 Estimates of a printing press (/panel/press_estimates, names panel.press_estimates.*). Added by hand (batch 28). Loaded by
// routes/panel.php inside its group. Only while M46 is on for the business.

use App\Modules\PressEstimates\Controllers\PressEstimateController;
use Illuminate\Support\Facades\Route;

Route::prefix('press_estimates')->name('press_estimates.')->middleware(['module:M46', 'permission:service.press.estimate.view'])->whereUuid('pressEstimate')->controller(PressEstimateController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{pressEstimate}', 'show')->name('show');

    Route::middleware('permission:service.press.estimate.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{pressEstimate}/edit', 'edit')->name('edit');
        Route::put('/{pressEstimate}', 'update')->name('update');
        Route::delete('/{pressEstimate}', 'destroy')->name('destroy');
        Route::post('/{pressEstimate}/quotation', 'quote')->name('quote');
    });
});
