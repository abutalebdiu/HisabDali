<?php

// M79.03 Leave. Added by hand (batch 19). Loaded by routes/panel.php inside its group: /panel/hr_leave for the office, and
// /panel/my_leave for an employee's own login. Only while M79 is on for the business.

use App\Modules\HrLeave\Controllers\LeaveBalanceController;
use App\Modules\HrLeave\Controllers\LeaveController;
use App\Modules\HrLeave\Controllers\LeaveSettingsController;
use App\Modules\HrLeave\Controllers\MyLeaveController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M79')->group(function () {
    Route::prefix('hr_leave')->name('hr_leave.')->group(function () {
        Route::middleware('permission:core.business.settings.update')->controller(LeaveSettingsController::class)->group(function () {
            Route::get('/settings', 'edit')->name('settings');
            Route::put('/settings', 'update')->name('settings.save');
        });

        Route::middleware('permission:hr.leave.view')->group(function () {
            Route::controller(LeaveController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/calendar', 'calendar')->name('calendar');
                Route::get('/{leave}', 'show')->name('show')->whereUuid('leave');
                Route::get('/{leave}/paper', 'paper')->name('paper')->whereUuid('leave');

                Route::middleware('permission:hr.leave.manage')->group(function () {
                    Route::get('/create', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::post('/{leave}/approve', 'approve')->name('approve')->whereUuid('leave');
                    Route::post('/{leave}/refuse', 'refuse')->name('refuse')->whereUuid('leave');
                    Route::post('/{leave}/cancel', 'cancel')->name('cancel')->whereUuid('leave');
                });
            });

            Route::controller(LeaveBalanceController::class)->group(function () {
                Route::get('/balances', 'index')->name('balances');
                Route::get('/balances.csv', 'csv')->name('balances.csv');
                Route::get('/balances/{employee}', 'person')->name('balances.person')->whereUuid('employee');
                Route::post('/balances/{employee}', 'adjust')->name('balances.adjust')->whereUuid('employee')->middleware('permission:hr.leave.manage');
            });
        });
    });

    Route::prefix('my_leave')->name('my_leave.')->controller(MyLeaveController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store')->middleware('throttle:20,1');
        Route::post('/{leave}/withdraw', 'withdraw')->name('withdraw')->whereUuid('leave');
        Route::get('/{leave}/paper', 'paper')->name('paper')->whereUuid('leave');
    });
});
