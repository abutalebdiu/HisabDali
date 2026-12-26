<?php

// M57.05 Cost and profit of flocks (/panel/poultry_profit, names panel.poultry_profit.*). Loaded by routes/panel.php inside its group. Added by hand (batch 35).

use App\Modules\PoultryProfit\Controllers\PoultryProfitController;
use Illuminate\Support\Facades\Route;

Route::prefix('poultry_profit')->name('poultry_profit.')->middleware(['module:M57', 'permission:agri.livestock.profit.view'])->controller(PoultryProfitController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/share', 'share')->name('share')->middleware('permission:core.ledger.expense.create');
    Route::post('/share', 'shareStore')->name('share.store')->middleware('permission:core.ledger.expense.create');
    Route::get('/{batch}', 'show')->name('show')->whereUuid('batch');
});
