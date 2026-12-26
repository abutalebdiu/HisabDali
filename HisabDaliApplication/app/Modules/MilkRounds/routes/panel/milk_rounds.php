<?php

// M58.05 The milk given to daily customers in the morning and in the evening (/panel/milk_rounds, names panel.milk_rounds.*). Loaded by
// routes/panel.php inside its group. Only while M58 is on. Who only delivers sees no price. Added by hand (batch 36).

use App\Modules\MilkRounds\Controllers\MilkRoundController;
use Illuminate\Support\Facades\Route;

Route::prefix('milk_rounds')->name('milk_rounds.')->middleware(['module:M58', 'permission:agri.livestock.milk.deliver'])->controller(MilkRoundController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'save')->name('save');
});
