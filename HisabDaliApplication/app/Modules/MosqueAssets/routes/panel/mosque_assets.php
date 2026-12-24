<?php

// M48.07 Assets and waqf land of a mosque (/panel/mosque_assets, names panel.mosque_assets.*). Loaded by routes/panel.php inside its
// group. Only while M48 is on. The numbers of deeds are private: everything needs community.mosque.asset.view. Added by hand (batch 30).

use App\Modules\MosqueAssets\Controllers\AssetsController;
use App\Modules\MosqueAssets\Controllers\AssetsListController;
use Illuminate\Support\Facades\Route;

Route::prefix('mosque_assets')->name('mosque_assets.')->middleware(['module:M48', 'permission:community.mosque.asset.view'])->whereUuid('asset')->group(function () {
    Route::middleware('permission:community.mosque.asset.manage')->group(function () {
        Route::get('/create', [AssetsController::class, 'create'])->name('create');
        Route::post('/', [AssetsController::class, 'store'])->name('store');
        Route::get('/look', [AssetsListController::class, 'look'])->name('look');
        Route::post('/look', [AssetsListController::class, 'saveLook'])->name('look.store');
        Route::get('/{asset}/edit', [AssetsController::class, 'edit'])->name('edit');
        Route::put('/{asset}', [AssetsController::class, 'update'])->name('update');
        Route::post('/{asset}/away', [AssetsController::class, 'away'])->name('away');
        Route::post('/{asset}/paper', [AssetsController::class, 'paper'])->name('paper');
        Route::post('/{asset}/income', [AssetsController::class, 'income'])->name('income');
        Route::delete('/{asset}', [AssetsController::class, 'destroy'])->name('destroy');
    });

    Route::get('/', [AssetsController::class, 'index'])->name('index');
    Route::get('/look/print', [AssetsListController::class, 'lookPaper'])->name('look.print');
    Route::get('/print', [AssetsListController::class, 'paper'])->name('print');
    Route::get('/report', [AssetsListController::class, 'report'])->name('report');
    Route::get('/{asset}', [AssetsController::class, 'show'])->name('show');
});
