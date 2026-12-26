<?php

// M59.02 Costs of cattle fattening (/panel/fat_costs, names panel.fat_costs.*). Loaded by routes/panel.php inside its group. Only while M59 is on. Added by hand (batch 36).

use App\Modules\FatCosts\Controllers\FatCostController;
use App\Modules\FatCosts\Controllers\FatFeedController;
use App\Modules\FatCosts\Controllers\FatHealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('fat_costs')->name('fat_costs.')->middleware(['module:M59', 'permission:agri.livestock.unit.view'])->group(function () {
    Route::get('/', [FatCostController::class, 'index'])->name('index');
    Route::middleware(['permission:agri.livestock.profit.view', 'permission:core.ledger.expense.create'])->group(function () {
        Route::get('/labour', [FatCostController::class, 'labour'])->name('labour');
        Route::post('/labour', [FatCostController::class, 'labourStore'])->name('labour.store');
    });

    Route::prefix('feed')->name('feed.')->controller(FatFeedController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('permission:agri.livestock.record.create')->group(function () {
            Route::post('/', 'save')->name('store');
            Route::post('/repeat', 'repeat')->name('repeat');
        });
        Route::get('/{feeding}', 'show')->name('show')->whereUuid('feeding');
        Route::post('/{feeding}/undo', 'undo')->name('undo')->whereUuid('feeding')->middleware('permission:agri.livestock.record.cancel');
    });

    Route::prefix('health')->name('health.')->controller(FatHealthController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('permission:agri.livestock.record.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
        });
    });
});
