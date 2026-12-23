<?php

// M46.04 Paper and ink of a printing press (/panel/press_stock, names panel.press_stock.*). Added by hand (batch 29). Loaded by
// routes/panel.php inside its group. Only while M46 is on for the business. What goods cost: PaperStock::seesValue() and JobCost::sees().

use App\Modules\PressStock\Controllers\PressStockController;
use App\Modules\PressStock\Controllers\PressStockReportController;
use App\Modules\PressStock\Controllers\PressUseController;
use Illuminate\Support\Facades\Route;

Route::prefix('press_stock')->name('press_stock.')->middleware(['module:M46', 'permission:service.press.stock.view'])->group(function () {
    Route::get('/', [PressStockController::class, 'index'])->name('index');

    Route::middleware('permission:core.inventory.item.create')->group(function () {
        Route::get('/goods/create', [PressStockController::class, 'create'])->name('goods.create');
        Route::post('/goods', [PressStockController::class, 'store'])->name('goods.store');
        Route::post('/papers', [PressStockController::class, 'paper'])->name('paper');
    });

    // Rates of the press are for who may write them.
    Route::middleware('permission:service.press.rate.manage')->group(function () {
        Route::get('/prices', [PressStockController::class, 'prices'])->name('prices');
        Route::post('/prices', [PressStockController::class, 'takePrices'])->name('prices.take');
    });

    Route::get('/uses', [PressUseController::class, 'index'])->name('uses.index');
    Route::middleware('permission:service.press.stock.record')->group(function () {
        Route::get('/uses/create', [PressUseController::class, 'create'])->name('uses.create');
        Route::post('/uses', [PressUseController::class, 'store'])->name('uses.store');
    });
    Route::get('/uses/{pressUse}', [PressUseController::class, 'show'])->name('uses.show')->whereUuid('pressUse');
    Route::post('/uses/{pressUse}/undo', [PressUseController::class, 'undo'])->name('uses.undo')->whereUuid('pressUse')->middleware('permission:service.press.stock.manage');

    Route::get('/report', [PressStockReportController::class, 'report'])->name('report');
});

// What jobs cost, with who may see what an estimate costs.
Route::get('press_costs', [PressStockReportController::class, 'costs'])->name('press_costs.index')->middleware(['module:M46', 'permission:service.press.estimate.cost']);
