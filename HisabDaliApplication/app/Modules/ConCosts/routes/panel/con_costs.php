<?php

// M45.02 Costs of the sites (/panel/con_costs). Added by hand (batch 28). Loaded by routes/panel.php inside its group:
// names panel.con_costs.*. Only while M45 is on for the business.
//
//   route('panel.con_costs.create', ['project' => $id, 'kind' => 'hire'])   a new cost of a project

use App\Modules\ConCosts\Controllers\SiteCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('con_costs')->name('con_costs.')->middleware(['module:M45', 'permission:service.contractor.cost.view'])->group(function () {
    Route::get('/', [SiteCostController::class, 'index'])->name('index');

    Route::middleware('permission:service.contractor.cost.create')->group(function () {
        Route::get('/create', [SiteCostController::class, 'create'])->name('create');
        Route::post('/', [SiteCostController::class, 'store'])->name('store');
    });

    Route::get('/{voucher}', [SiteCostController::class, 'show'])->name('show')->whereUuid('voucher');

    Route::middleware('permission:service.contractor.cost.manage')->group(function () {
        Route::post('/{voucher}/undo', [SiteCostController::class, 'undo'])->name('undo')->whereUuid('voucher');
        Route::post('/machines/{row}/undo', [SiteCostController::class, 'undoMachine'])->name('machines.undo')->whereUuid('row');
    });
});
