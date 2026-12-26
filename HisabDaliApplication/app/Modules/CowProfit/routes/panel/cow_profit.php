<?php

// M58.06 Profit by cow (/panel/cow_profit, names panel.cow_profit.*). Loaded by routes/panel.php inside its group. Only while M58 is on. Added by hand (batch 36).

use App\Modules\CowProfit\Controllers\CowProfitController;
use Illuminate\Support\Facades\Route;

Route::prefix('cow_profit')->name('cow_profit.')->middleware(['module:M58', 'permission:agri.livestock.profit.view'])->controller(CowProfitController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{cow}', 'show')->name('show')->whereUuid('cow');
});
