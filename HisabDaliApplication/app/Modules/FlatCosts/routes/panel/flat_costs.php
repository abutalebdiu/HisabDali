<?php

// M50.03, M50.04 Costs of a building (/panel/flat_costs, names panel.flat_costs.*). Added by hand (batch 31).
// Loaded by routes/panel.php inside its group. Only while M50 is on for the business. Big repairs are /panel/building_works (CommunityWorks).

use App\Modules\FlatCosts\Controllers\FlatAskController;
use App\Modules\FlatCosts\Controllers\FlatCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('flat_costs')->name('flat_costs.')->middleware(['module:M50', 'permission:community.building.cost.view'])->group(function () {
    Route::controller(FlatCostController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create')->middleware('permission:community.building.cost.record');
        Route::post('/', 'store')->name('store')->middleware('permission:community.building.cost.record');
        Route::post('/{voucher}/undo', 'undo')->name('undo')->whereUuid('voucher')->middleware('permission:community.building.cost.manage');
    });

    // What is asked from the flats is a due, so it needs the right to set charges.
    Route::controller(FlatAskController::class)->middleware('permission:community.building.charge.manage')->group(function () {
        Route::get('/ask', 'create')->name('ask');
        Route::post('/ask', 'store')->name('ask.store');
        Route::get('/meters', 'meters')->name('meters')->middleware('permission:core.ledger.meter.view');
        Route::post('/meters', 'storeMeters')->name('meters.store')->middleware('permission:core.ledger.meter.view');
    });
});
