<?php

use App\Modules\Assets\Controllers\AssetController;
use Illuminate\Support\Facades\Route;

// M33.01 Asset register. URL /panel/assets, route names panel.assets.*.
// Land plots use the Farm module's /panel/plots pages (agri.farm.plot.*).
Route::prefix('assets')->name('assets.')->group(function () {
    Route::get('/', [AssetController::class, 'index'])->name('index')->middleware('permission:core.asset.asset.view');
    Route::get('/create', [AssetController::class, 'create'])->name('create')->middleware('permission:core.asset.asset.create');
    Route::post('/', [AssetController::class, 'store'])->name('store')->middleware('permission:core.asset.asset.create');
    Route::get('/{asset}', [AssetController::class, 'show'])->name('show')->middleware('permission:core.asset.asset.view');
    Route::get('/{asset}/edit', [AssetController::class, 'edit'])->name('edit')->middleware('permission:core.asset.asset.update');
    Route::put('/{asset}', [AssetController::class, 'update'])->name('update')->middleware('permission:core.asset.asset.update');
    Route::post('/{asset}/status', [AssetController::class, 'status'])->name('status')->middleware('permission:core.asset.asset.update');
    Route::post('/{asset}/restore', [AssetController::class, 'restore'])->name('restore')->middleware('permission:core.asset.asset.update');
    Route::delete('/{asset}', [AssetController::class, 'destroy'])->name('destroy')->middleware('permission:core.asset.asset.delete');
});
