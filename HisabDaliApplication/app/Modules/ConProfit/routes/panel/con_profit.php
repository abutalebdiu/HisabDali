<?php

// M45.06 Profit and loss of projects. Added by hand (batch 28). Loaded by routes/panel.php: /panel/con_profit, names panel.con_profit.*.

use App\Modules\ConProfit\Controllers\ConProfitController;
use Illuminate\Support\Facades\Route;

Route::prefix('con_profit')->name('con_profit.')->middleware(['module:M45', 'permission:service.contractor.profit.view'])->group(function () {
    Route::get('/', [ConProfitController::class, 'index'])->name('index');
    Route::get('/{conProject}', [ConProfitController::class, 'show'])->name('show')->whereUuid('conProject');
});
