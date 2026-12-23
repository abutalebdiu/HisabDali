<?php

// M38 The daily deposit of drivers: what each has to bring (/panel/daily_targets) and what came in (/panel/daily_deposits).
// Added by hand (batch 21). Loaded by routes/panel.php inside its group. Only while M38 is on for the business.

use App\Modules\DailyDeposits\Controllers\BackdatedController;
use App\Modules\DailyDeposits\Controllers\DailyArrearsController;
use App\Modules\DailyDeposits\Controllers\DailyDayController;
use App\Modules\DailyDeposits\Controllers\DailyDepositController;
use App\Modules\DailyDeposits\Controllers\DailySettingsController;
use App\Modules\DailyDeposits\Controllers\DailyTargetController;
use App\Modules\DailyDeposits\Controllers\DriverDepositController;
use App\Modules\DailyDeposits\Controllers\LetOffController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M38')->group(function () {
    Route::prefix('daily_deposits')->name('daily_deposits.')->group(function () {
        Route::middleware('permission:core.business.settings.update')->controller(DailySettingsController::class)->group(function () {
            Route::get('/settings', 'edit')->name('settings');
            Route::put('/settings', 'update')->name('settings.save');
        });

        Route::middleware('permission:transport.collection.deposit.view')->group(function () {
            Route::get('/', [DailyDepositController::class, 'index'])->name('index');
            Route::get('/{deposit}', [DailyDepositController::class, 'show'])->name('show')->whereUuid('deposit');
            Route::get('/{deposit}/receipt', [DailyDepositController::class, 'receipt'])->name('receipt')->whereUuid('deposit');
            Route::get('/drivers/{driver}', [DriverDepositController::class, 'show'])->name('driver')->whereUuid('driver');

            Route::middleware('permission:transport.collection.deposit.create')->group(function () {
                Route::post('/', [DailyDepositController::class, 'store'])->name('store');
                Route::post('/drivers/{driver}', [DriverDepositController::class, 'store'])->name('driver.store')->whereUuid('driver');
                Route::post('/days/{dailyDay}/stood', [DailyDayController::class, 'stood'])->name('stood')->whereUuid('dailyDay');
                Route::post('/days/{dailyDay}/change', [DailyDayController::class, 'change'])->name('change')->whereUuid('dailyDay');
                Route::post('/days/{dailyDay}/again', [DailyDayController::class, 'again'])->name('again')->whereUuid('dailyDay');
            });

            // Batch 22 (M38.04): let off or given up; the right goes by the kind (LetOffRequest, LetOffController).
            Route::post('/drivers/{driver}/let_offs', [LetOffController::class, 'store'])->name('let_offs.store')->whereUuid('driver');
            Route::post('/let_offs/{letOff}/reverse', [LetOffController::class, 'reverse'])->name('let_offs.reverse')->whereUuid('letOff');

            Route::post('/{deposit}/reverse', [DailyDepositController::class, 'reverse'])->name('reverse')->whereUuid('deposit')->middleware('permission:transport.collection.deposit.reverse');
        });
    });

    // Batch 22: what goes on from day to day (M38.03), and what was written later than its day (M38.05).
    Route::get('/daily_arrears', [DailyArrearsController::class, 'index'])->name('daily_arrears.index')->middleware('permission:transport.collection.deposit.view');
    Route::get('/daily_backdated', [BackdatedController::class, 'index'])->name('daily_backdated.index')->middleware('permission:transport.collection.backdated.view');

    Route::prefix('daily_targets')->name('daily_targets.')->controller(DailyTargetController::class)->middleware('permission:transport.collection.target.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{target}', 'show')->name('show')->whereUuid('target');

        Route::middleware('permission:transport.collection.target.manage')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::get('/create', 'create')->name('create');
            Route::post('/one', 'storeOne')->name('store_one');
            Route::post('/raise', 'raise')->name('raise');
            Route::put('/{target}', 'update')->name('update')->whereUuid('target');
            Route::post('/{target}/stop', 'stop')->name('stop')->whereUuid('target');
        });
    });
});
