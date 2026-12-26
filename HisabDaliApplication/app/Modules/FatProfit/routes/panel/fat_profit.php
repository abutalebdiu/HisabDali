<?php

// M59.05 Cost and profit of cattle fattening (/panel/fat_profit, names panel.fat_profit.*). Loaded by routes/panel.php inside its group. Only while M59 is on. Added by hand (batch 36).

use App\Modules\FatProfit\Controllers\FatProfitController;
use Illuminate\Support\Facades\Route;

Route::prefix('fat_profit')->name('fat_profit.')->middleware(['module:M59', 'permission:agri.livestock.profit.view'])->controller(FatProfitController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{animal}', 'show')->name('show')->whereUuid('animal');
});
