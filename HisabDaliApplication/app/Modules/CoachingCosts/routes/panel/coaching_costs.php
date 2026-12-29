<?php

// M74.05 Costs of a coaching centre (/panel/coaching_costs, names panel.coaching_costs.*) and what each batch leaves over
// (/panel/coaching_profit, panel.coaching_profit.*). Loaded by routes/panel.php inside its group. Only while M74 is on.
// Added by hand (batch 44).

use App\Modules\CoachingCosts\Controllers\CoachingCostController;
use App\Modules\CoachingCosts\Controllers\CoachingProfitController;
use Illuminate\Support\Facades\Route;

Route::prefix('coaching_costs')->name('coaching_costs.')->middleware('module:M74')->controller(CoachingCostController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:education.coaching.cost.view');

    Route::middleware('permission:education.coaching.cost.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{voucher}/undo', 'undo')->name('undo')->whereUuid('voucher');
    });
});

Route::get('coaching_profit', CoachingProfitController::class)->name('coaching_profit.index')->middleware(['module:M74', 'permission:education.coaching.profit.view']);
