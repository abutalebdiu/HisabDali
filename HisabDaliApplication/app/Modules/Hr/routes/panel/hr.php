<?php

// M79.01 Employees and M79.02 attendance. Added by hand (batch 18). Loaded by routes/panel.php inside its group:
// /panel/employees, /panel/hr_attendance, /panel/hr_settings, and /panel/my_attendance for an employee's own login.
// Everything here is only there while M79 is on for the business (/panel/modules).

use App\Modules\Hr\Controllers\EmployeeController;
use App\Modules\Hr\Controllers\HrAttendanceController;
use App\Modules\Hr\Controllers\HrSettingsController;
use App\Modules\Hr\Controllers\MyAttendanceController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M79')->group(function () {
    Route::prefix('employees')->name('employees.')->middleware('permission:hr.employee.view')->controller(EmployeeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{employee}', 'show')->name('show')->whereUuid('employee');
        Route::get('/{employee}/photo', 'photo')->name('photo')->whereUuid('employee');
        Route::post('/{employee}/nid', 'reveal')->name('nid')->whereUuid('employee')->middleware(['permission:hr.employee.nid', 'throttle:20,1']);

        Route::middleware('permission:hr.employee.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/take-over/{worker}', 'takeOver')->name('take_over')->whereUuid('worker');
            Route::get('/{employee}/edit', 'edit')->name('edit')->whereUuid('employee');
            Route::put('/{employee}', 'update')->name('update')->whereUuid('employee');
            Route::post('/{employee}/move', 'move')->name('move')->whereUuid('employee');
            Route::delete('/{employee}/photo', 'removePhoto')->name('photo.remove')->whereUuid('employee');
        });
    });

    Route::prefix('hr_attendance')->name('hr_attendance.')->middleware('permission:hr.attendance.view')->controller(HrAttendanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/month', 'month')->name('month');
        Route::get('/month.csv', 'csv')->name('csv');
        Route::get('/person/{employee}', 'person')->name('person')->whereUuid('employee');
        Route::get('/day/{employee}/{day}', 'dayForm')->name('day')->whereUuid('employee');

        Route::middleware('permission:hr.attendance.manage')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/day/{employee}/{day}', 'daySave')->name('day.save')->whereUuid('employee');
            Route::post('/month/close', 'close')->name('close');
            // The owner alone opens a closed month again.
            Route::post('/month/reopen', 'reopen')->name('reopen')->middleware('permission:core.business.settings.update');
            Route::get('/code', 'code')->name('code');
        });
    });

    Route::prefix('hr_settings')->name('hr_settings.')->middleware('permission:core.business.settings.update')->controller(HrSettingsController::class)->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
    });

    Route::prefix('my_attendance')->name('my_attendance.')->controller(MyAttendanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('throttle:20,1')->group(function () {
            Route::post('/in', 'comeIn')->name('in');
            Route::post('/out', 'goOut')->name('out');
        });
    });
});
