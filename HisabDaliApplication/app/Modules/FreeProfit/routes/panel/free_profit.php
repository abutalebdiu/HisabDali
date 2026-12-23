<?php

// M47.06 Profit of projects and money from abroad. Added by hand (batch 29). Loaded by routes/panel.php: /panel/free_profit, names panel.free_profit.*.

use App\Modules\FreeProfit\Controllers\FreeProfitController;
use Illuminate\Support\Facades\Route;

Route::prefix('free_profit')->name('free_profit.')->middleware(['module:M47', 'permission:service.freelance.profit.view'])->group(function () {
    Route::get('/', [FreeProfitController::class, 'index'])->name('index');
    Route::get('/foreign', [FreeProfitController::class, 'foreign'])->name('foreign');
    Route::put('/adviser', [FreeProfitController::class, 'adviser'])->name('adviser')->middleware('permission:service.freelance.project.manage');
    Route::get('/{freeProject}', [FreeProfitController::class, 'show'])->name('show')->whereUuid('freeProject');
});
