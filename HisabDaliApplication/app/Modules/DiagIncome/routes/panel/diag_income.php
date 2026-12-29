<?php

// M77.02 Income of a diagnostic centre: /panel/diag_income, names panel.diag_income.*. Loaded by routes/panel.php inside its group.
// Only while M77 is on. Added by hand (batch 45).

use App\Modules\DiagIncome\Controllers\DiagIncomeController;
use Illuminate\Support\Facades\Route;

Route::get('/diag_income', DiagIncomeController::class)->name('diag_income.index')->middleware(['module:M77', 'permission:health.diagnostic.income.view']);
