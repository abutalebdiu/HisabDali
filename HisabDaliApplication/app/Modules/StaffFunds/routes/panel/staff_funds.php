<?php

// M79.10 Tax on salary, provident fund and gratuity. Added by hand (batch 26). Loaded by routes/panel.php inside its group:
// /panel/staff_funds for the office (hr.fund.*, only to whom the owner gives it) and /panel/my_fund for an employee's own
// login. Only while M79 is on for the business; every part is off until it is switched on in the settings.

use App\Modules\StaffFunds\Controllers\GratuityController;
use App\Modules\StaffFunds\Controllers\MyFundController;
use App\Modules\StaffFunds\Controllers\ProvidentFundController;
use App\Modules\StaffFunds\Controllers\SalaryTaxController;
use App\Modules\StaffFunds\Controllers\StaffFundController;
use App\Modules\StaffFunds\Controllers\TaxDepositController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M79')->group(function () {
    Route::prefix('staff_funds')->name('staff_funds.')->middleware('permission:hr.fund.view')->group(function () {
        Route::get('/', [StaffFundController::class, 'index'])->name('index');

        Route::middleware('permission:hr.fund.manage')->group(function () {
            Route::get('/settings', [StaffFundController::class, 'settings'])->name('settings');
            Route::put('/settings/{part}', [StaffFundController::class, 'save'])->name('settings.save')->whereIn('part', ['tax', 'pf', 'gratuity']);
        });

        // Every voucher of the funds is taken back the same way.
        Route::post('/vouchers/{voucher}/undo', [StaffFundController::class, 'undo'])->name('undo')->whereUuid('voucher')->middleware('permission:hr.fund.pay');

        Route::prefix('tax')->name('tax.')->group(function () {
            Route::get('/', [SalaryTaxController::class, 'index'])->name('index');
            Route::get('/{employee}', [SalaryTaxController::class, 'show'])->name('show')->whereUuid('employee');
            Route::get('/{employee}/certificate', [SalaryTaxController::class, 'certificate'])->name('certificate')->whereUuid('employee');

            Route::middleware('permission:hr.fund.manage')->group(function () {
                Route::put('/{employee}', [SalaryTaxController::class, 'save'])->name('save')->whereUuid('employee');
                Route::put('/sheet/{run}/{line}', [SalaryTaxController::class, 'month'])->name('month')->whereUuid('run')->whereUuid('line');
            });
        });

        Route::prefix('deposits')->name('deposits.')->controller(TaxDepositController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store')->middleware('permission:hr.fund.pay');
        });

        Route::prefix('pf')->name('pf.')->controller(ProvidentFundController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{employee}', 'show')->name('show')->whereUuid('employee');

            Route::middleware('permission:hr.fund.manage')->group(function () {
                Route::post('/join', 'joinMany')->name('join_many');
                Route::post('/{employee}/join', 'join')->name('join')->whereUuid('employee');
                Route::post('/{employee}/stop', 'stop')->name('stop')->whereUuid('employee');
            });

            Route::middleware('permission:hr.fund.pay')->group(function () {
                Route::post('/interest', 'interest')->name('interest');
                Route::post('/move', 'move')->name('move');
                Route::post('/{employee}/opening', 'opening')->name('opening')->whereUuid('employee');
                Route::post('/{employee}/paid', 'paid')->name('paid')->whereUuid('employee');
                Route::post('/rows/{batch}/undo', 'undoRows')->name('undo_rows')->whereUuid('batch');
            });
        });

        Route::prefix('gratuity')->name('gratuity.')->controller(GratuityController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store')->middleware('permission:hr.fund.pay');
        });
    });

    Route::get('my_fund', [MyFundController::class, 'index'])->name('my_fund.index');
});
