<?php

// M09.01 / M09.02 Stock: list by store, item stock card, opening stock, stock changes and their papers. Written by hand (batch 3).
// Loaded by routes/panel.php inside its group: URL /panel/stock, route names panel.stock.*.

use App\Modules\Stock\Controllers\OpeningStockController;
use App\Modules\Stock\Controllers\StockController;
use App\Modules\Stock\Controllers\StockEntryController;
use App\Modules\Stock\Controllers\StockMoveController;
use Illuminate\Support\Facades\Route;

Route::prefix('stock')->name('stock.')->group(function () {
    Route::get('/', [StockController::class, 'index'])->name('index')->middleware('permission:core.inventory.stock.view');
    Route::get('/items/{item}', [StockController::class, 'card'])->name('card')->middleware('permission:core.inventory.stock.view');

    Route::get('/opening/create', [OpeningStockController::class, 'create'])->name('opening_create')->middleware('permission:core.inventory.stock.opening');
    Route::post('/opening', [OpeningStockController::class, 'store'])->name('opening_store')->middleware('permission:core.inventory.stock.opening');

    Route::get('/move/create', [StockMoveController::class, 'create'])->name('move_create')->middleware('permission:core.inventory.stock.adjust');
    Route::post('/move', [StockMoveController::class, 'store'])->name('move_store')->middleware('permission:core.inventory.stock.adjust');

    Route::get('/papers', [StockEntryController::class, 'index'])->name('papers')->middleware('permission:core.inventory.stock.view');
    Route::get('/papers/{stockEntry}', [StockEntryController::class, 'show'])->name('paper')->middleware('permission:core.inventory.stock.view');
    Route::post('/papers/{stockEntry}/reverse', [StockEntryController::class, 'reverse'])->name('paper_reverse')->middleware('permission:core.inventory.stock.reverse');
});
