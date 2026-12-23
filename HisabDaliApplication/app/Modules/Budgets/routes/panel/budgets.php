<?php

// M23.07 The monthly budget (/panel/budgets): what was meant to be spent next to what was spent, the months, the form, and when to be warned.
// Added by hand (batch 23). Loaded by routes/panel.php inside its group. M23 is on for every business.

use App\Modules\Budgets\Controllers\BudgetController;
use App\Modules\Budgets\Controllers\BudgetSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('budgets')->name('budgets.')->group(function () {
    Route::middleware('permission:core.report.budget.view')->controller(BudgetController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/months', 'months')->name('months');

        Route::middleware('permission:core.report.budget.manage')->group(function () {
            Route::get('/edit', 'edit')->name('edit');
            Route::put('/', 'save')->name('save');
            Route::get('/settings', [BudgetSettingsController::class, 'edit'])->name('settings');
            Route::put('/settings', [BudgetSettingsController::class, 'update'])->name('settings.save');
        });
    });
});
