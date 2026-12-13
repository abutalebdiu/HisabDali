<?php

use App\Modules\Items\Controllers\ItemController;
use Illuminate\Support\Facades\Route;

// M04.02 / M09.01 Products and stock. URL /panel/items, route names panel.items.*.
Route::prefix('items')->name('items.')->group(function () {
    Route::get('/', [ItemController::class, 'index'])->name('index')->middleware('permission:core.inventory.item.view');
    Route::get('/create', [ItemController::class, 'create'])->name('create')->middleware('permission:core.inventory.item.create');
    Route::post('/', [ItemController::class, 'store'])->name('store')->middleware('permission:core.inventory.item.create');
    Route::get('/{item}', [ItemController::class, 'show'])->name('show')->middleware('permission:core.inventory.item.view');
    Route::get('/{item}/edit', [ItemController::class, 'edit'])->name('edit')->middleware('permission:core.inventory.item.update');
    Route::put('/{item}', [ItemController::class, 'update'])->name('update')->middleware('permission:core.inventory.item.update');
    Route::post('/{item}/archive', [ItemController::class, 'archive'])->name('archive')->middleware('permission:core.inventory.item.update');
    Route::post('/{item}/restore', [ItemController::class, 'restore'])->name('restore')->middleware('permission:core.inventory.item.update');
});
