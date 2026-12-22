<?php

// M79.04, M79.05, M79.07, M79.08 Pay. Added by hand (batch 19). Loaded by routes/panel.php inside its group:
// /panel/salaries (who is paid how), /panel/payroll (runs and slips), /panel/pay_bonuses, /panel/payroll_settings,
// and /panel/my_payslips for an employee's own login. Only there while M79 is on for the business.

use App\Modules\Payroll\Controllers\MyPayslipController;
use App\Modules\Payroll\Controllers\PayBonusController;
use App\Modules\Payroll\Controllers\PayrollSettingsController;
use App\Modules\Payroll\Controllers\PayRunController;
use App\Modules\Payroll\Controllers\PayStructureController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M79')->group(function () {
    Route::prefix('salaries')->name('salaries.')->middleware('permission:hr.salary.view')->controller(PayStructureController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{employee}', 'show')->name('show')->whereUuid('employee');

        Route::middleware('permission:hr.salary.manage')->group(function () {
            Route::get('/{employee}/create', 'create')->name('create')->whereUuid('employee');
            Route::post('/{employee}', 'store')->name('store')->whereUuid('employee');
            Route::post('/structures/{structure}/take_back', 'takeBack')->name('take_back')->whereUuid('structure');
            Route::get('/structures/{structure}/copy', 'copyForm')->name('copy')->whereUuid('structure');
            Route::post('/structures/{structure}/copy', 'copy')->name('copy.store')->whereUuid('structure');
        });
    });

    Route::prefix('payroll')->name('payroll.')->middleware('permission:hr.salary.view')->controller(PayRunController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{run}', 'show')->name('show')->whereUuid('run');
        Route::get('/{run}/sheet.csv', 'csv')->name('csv')->whereUuid('run');
        Route::get('/{run}/slips', 'slips')->name('slips')->whereUuid('run');
        Route::get('/{run}/lines/{line}', 'line')->name('line')->whereUuid(['run', 'line']);
        Route::get('/{run}/lines/{line}/slip', 'slip')->name('slip')->whereUuid(['run', 'line']);

        Route::middleware('permission:hr.salary.manage')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('/bonus/{bonus}', 'storeBonus')->name('store_bonus')->whereUuid('bonus');
            Route::post('/{run}/work', 'work')->name('work')->whereUuid('run');
            Route::post('/{run}/check', 'check')->name('check')->whereUuid('run');
            Route::delete('/{run}', 'drop')->name('drop')->whereUuid('run');
            Route::put('/{run}/lines/{line}/typed', 'typed')->name('typed')->whereUuid(['run', 'line']);
            Route::post('/{run}/lines/{line}/changes', 'change')->name('change')->whereUuid(['run', 'line']);
            Route::delete('/{run}/lines/{line}/changes/{change}', 'unchange')->name('unchange')->whereUuid(['run', 'line', 'change']);
        });

        Route::middleware('permission:hr.salary.approve')->group(function () {
            Route::post('/{run}/approve', 'approve')->name('approve')->whereUuid('run');
            Route::post('/{run}/reverse', 'reverse')->name('reverse')->whereUuid('run');
            Route::get('/{run}/sms', 'sms')->name('sms')->whereUuid('run');
            Route::post('/{run}/sms', 'sendSms')->name('sms.send')->whereUuid('run')->middleware('throttle:10,1');
        });
    });

    Route::prefix('pay_bonuses')->name('pay_bonuses.')->middleware('permission:hr.salary.view')->controller(PayBonusController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{bonus}', 'show')->name('show')->whereUuid('bonus');

        Route::middleware('permission:hr.salary.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{bonus}/edit', 'edit')->name('edit')->whereUuid('bonus');
            Route::put('/{bonus}', 'update')->name('update')->whereUuid('bonus');
            Route::post('/{bonus}/cancel', 'cancel')->name('cancel')->whereUuid('bonus');
        });
    });

    Route::prefix('payroll_settings')->name('payroll_settings.')->middleware('permission:core.business.settings.update')->controller(PayrollSettingsController::class)->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
    });

    Route::prefix('my_payslips')->name('my_payslips.')->controller(MyPayslipController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{line}', 'show')->name('show')->whereUuid('line');
        Route::get('/{line}/print', 'print')->name('print')->whereUuid('line');
    });
});
