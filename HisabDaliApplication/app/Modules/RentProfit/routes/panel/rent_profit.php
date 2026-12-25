<?php

// M55.06 Profit and loss by house (/panel/rent_profit, name panel.rent_profit.index). Added by hand (batch 34). Loaded by routes/panel.php inside its group. Only while M55 is on.

use App\Modules\RentProfit\Controllers\RentProfitController;
use Illuminate\Support\Facades\Route;

Route::get('rent_profit', [RentProfitController::class, 'index'])->name('rent_profit.index')->middleware(['module:M55', 'permission:home.rent.report.view']);
