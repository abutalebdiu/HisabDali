<?php

// M85.06 Cost and profit by cycle, and by round of the hatchery (/panel/fish_profit, names panel.fish_profit.*). Loaded by routes/panel.php inside its group. Added by hand (batch 48).

use App\Modules\FishProfit\Controllers\FishProfitController;
use Illuminate\Support\Facades\Route;

Route::prefix('fish_profit')->name('fish_profit.')->middleware(['module:M85', 'permission:agri.livestock.profit.view'])->controller(FishProfitController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/hatchery', 'hatchery')->name('hatchery');
    Route::get('/{cycle}', 'show')->name('show')->whereUuid('cycle');
    Route::post('/{cycle}/counted', 'counted')->name('counted')->whereUuid('cycle')->middleware('permission:agri.livestock.unit.manage');
});
