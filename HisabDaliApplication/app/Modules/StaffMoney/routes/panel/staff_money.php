<?php

// M79.06 Advances and M79.09 what employees are owed and paid. Added by hand (batch 19). Loaded by routes/panel.php inside its
// group: /panel/staff_book, /panel/staff_payments, /panel/staff_advances for the office, and /panel/my_salary for an employee's
// own login. Only while M79 is on for the business. Paying needs the right to see salaries too.

use App\Modules\StaffMoney\Controllers\MySalaryController;
use App\Modules\StaffMoney\Controllers\StaffAdvanceController;
use App\Modules\StaffMoney\Controllers\StaffBookController;
use App\Modules\StaffMoney\Controllers\StaffPaymentController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M79')->group(function () {
    Route::prefix('staff_advances/settings')->name('staff_advances.settings')->middleware('permission:core.business.settings.update')->controller(StaffAdvanceController::class)->group(function () {
        Route::get('/', 'settings');
        Route::put('/', 'saveSettings')->name('.save');
    });

    Route::middleware('permission:hr.salary.view')->group(function () {
        Route::prefix('staff_book')->name('staff_book.')->controller(StaffBookController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/list.csv', 'csv')->name('csv');
            Route::get('/{employee}', 'show')->name('show')->whereUuid('employee');
            Route::get('/{employee}/statement.csv', 'statementCsv')->name('statement.csv')->whereUuid('employee');
        });

        Route::prefix('staff_payments')->name('staff_payments.')->controller(StaffPaymentController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{payment}', 'show')->name('show')->whereUuid('payment');

            Route::middleware('permission:hr.salary.pay')->group(function () {
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::post('/{payment}/undo', 'undo')->name('undo')->whereUuid('payment');
            });
        });

        Route::prefix('staff_advances')->name('staff_advances.')->controller(StaffAdvanceController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{advance}', 'show')->name('show')->whereUuid('advance');

            Route::middleware('permission:hr.salary.pay')->group(function () {
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::post('/before', 'adopt')->name('adopt');
                Route::post('/{advance}/approve', 'approve')->name('approve')->whereUuid('advance');
                Route::post('/{advance}/refuse', 'refuse')->name('refuse')->whereUuid('advance');
                Route::post('/{advance}/back', 'back')->name('back')->whereUuid('advance');
                Route::post('/{advance}/undo_back', 'undoBack')->name('undo_back')->whereUuid('advance');
                Route::post('/{advance}/put_off', 'putOff')->name('put_off')->whereUuid('advance');
                Route::post('/{advance}/replan', 'replan')->name('replan')->whereUuid('advance');
                Route::post('/{advance}/cancel', 'cancel')->name('cancel')->whereUuid('advance');
            });
        });
    });

    Route::prefix('my_salary')->name('my_salary.')->controller(MySalaryController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/advance', 'ask')->name('ask')->middleware('throttle:20,1');
        Route::post('/advance/{advance}/withdraw', 'withdraw')->name('withdraw')->whereUuid('advance');
    });
});
