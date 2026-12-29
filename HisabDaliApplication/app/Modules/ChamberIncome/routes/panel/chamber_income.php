<?php

// M76.03 Income of the day of a doctor's chamber: /panel/chamber_income, names panel.chamber_income.*. Loaded by routes/panel.php inside its group.
// Only while M76 is on. Added by hand (batch 44).

use App\Modules\ChamberIncome\Controllers\ChamberIncomeController;
use Illuminate\Support\Facades\Route;

Route::get('/chamber_income', ChamberIncomeController::class)->name('chamber_income.index')->middleware(['module:M76', 'permission:health.chamber.income.view']);
