<?php

// M52.01, M52.02 The own book of a person or a family (/panel/home_money): today, writing, the months, one entry, a first budget.
// Added by hand (batch 32). Loaded by routes/panel.php inside its group: names panel.home_money.*.

use App\Modules\HomeMoney\Controllers\HomeBudgetController;
use App\Modules\HomeMoney\Controllers\HomeMoneyController;
use Illuminate\Support\Facades\Route;

Route::prefix('home_money')->name('home_money.')->middleware('module:M52')->group(function () {
    Route::controller(HomeMoneyController::class)->group(function () {
        Route::middleware('permission:home.personal.money.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/incomes', 'incomes')->name('incomes');
            Route::get('/expenses', 'expenses')->name('expenses');
            Route::get('/entries/{entry}', 'show')->name('show')->whereUuid('entry');
            Route::get('/entries/{entry}/receipt', 'photo')->name('photo')->whereUuid('entry');
        });
        // Whose entry may be changed is asked for each one (Entries::mayChange).
        Route::middleware('permission:home.personal.money.record')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/entries/{entry}/edit', 'edit')->name('edit')->whereUuid('entry');
            Route::put('/entries/{entry}', 'update')->name('update')->whereUuid('entry');
            Route::post('/entries/{entry}/undo', 'undo')->name('undo')->whereUuid('entry');
        });
    });
    Route::middleware('permission:core.report.budget.manage')->controller(HomeBudgetController::class)->group(function () {
        Route::get('/first_budget', 'create')->name('first_budget');
        Route::put('/first_budget', 'store')->name('first_budget.save');
    });
});
