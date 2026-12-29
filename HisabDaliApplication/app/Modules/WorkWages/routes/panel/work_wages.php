<?php

// M70.03, M71.03, M72.03 Wages of a small factory (/panel/factory_wages), a furniture workshop (/panel/furniture_wages) and a brick kiln
// (/panel/brick_wages): the same pages, names panel.factory_wages.* and so on; the trade is a default of each route. Loaded by routes/panel.php
// inside its group. Whoever writes wages sees them: both keys. Work is written also by who records production, and sees no sum then.
// Added by hand (batch 42).

use App\Modules\WorkWages\Controllers\WorkAttendanceController;
use App\Modules\WorkWages\Controllers\WorkEntryController;
use App\Modules\WorkWages\Controllers\WorkWageController;
use App\Modules\WorkWages\Controllers\WorkWageRateController;
use App\Modules\WorkWages\Controllers\WorkWageReckonController;
use App\Modules\WorkWages\Support\Trades;
use Illuminate\Support\Facades\Route;

foreach (Trades::keys() as $trade) {
    $t = Trades::get($trade);
    $name = $trade.'_wages';
    [$view, $manage, $work] = ['permission:'.$t['area'].'.wage.view', 'permission:'.$t['area'].'.wage.manage', 'permission:'.$t['area'].'.wage.manage,'.$t['record']];
    $before = count(Route::getRoutes()->getRoutes());

    Route::prefix($name)->name($name.'.')->middleware('module:'.$t['module'])->whereUuid(['party', 'run', 'payment', 'entry', 'workWageRate'])->group(function () use ($trade, $view, $manage, $work) {
        Route::middleware($view)->group(function () use ($manage) {
            Route::get('/', [WorkWageController::class, 'index'])->name('index');
            Route::get('/people/{party}', [WorkWageController::class, 'person'])->name('person');
            Route::get('/runs/{run}', [WorkWageReckonController::class, 'show'])->name('run');
            Route::get('/runs/{run}/slip', [WorkWageReckonController::class, 'slip'])->name('slip');
            Route::get('/report', [WorkWageController::class, 'report'])->name('report');
            Route::get('/rates', [WorkWageRateController::class, 'index'])->name('rates.index');

            Route::middleware($manage)->group(function () {
                Route::get('/rates/create', [WorkWageRateController::class, 'create'])->name('rates.create');
                Route::post('/rates', [WorkWageRateController::class, 'store'])->name('rates.store');
                Route::get('/rates/{workWageRate}/edit', [WorkWageRateController::class, 'edit'])->name('rates.edit');
                Route::put('/rates/{workWageRate}', [WorkWageRateController::class, 'update'])->name('rates.update');
                Route::delete('/rates/{workWageRate}', [WorkWageRateController::class, 'destroy'])->name('rates.destroy');
                Route::post('/people', [WorkWageController::class, 'add'])->name('add');
                Route::post('/people/{party}/here', [WorkWageController::class, 'here'])->name('here');
                Route::post('/since', [WorkWageController::class, 'since'])->name('since');
                Route::get('/reckon', [WorkWageReckonController::class, 'create'])->name('reckon');
                Route::post('/reckon', [WorkWageReckonController::class, 'store'])->name('reckon.store');
                Route::post('/runs/{run}/undo', [WorkWageReckonController::class, 'undo'])->name('undo');
                Route::get('/pay', [WorkWageReckonController::class, 'pay'])->name('pay');
                Route::post('/pay', [WorkWageReckonController::class, 'give'])->name('pay.store');
                Route::post('/payments/{payment}/undo', [WorkWageReckonController::class, 'undoPayment'])->name('payment.undo');
                Route::post('/work/{entry}/sum', [WorkEntryController::class, 'agree'])->name('work.agree');
            });
        });

        Route::get('/work', [WorkEntryController::class, 'index'])->name('work')->middleware($view.','.substr($work, 11));
        Route::post('/work', [WorkEntryController::class, 'store'])->name('work.store')->middleware($work);
        Route::post('/work/{entry}/drop', [WorkEntryController::class, 'drop'])->name('work.drop')->middleware($work);

        Route::get('/attendance', [WorkAttendanceController::class, 'index'])->name('attendance')->middleware($view.',hr.attendance.view');
        Route::post('/attendance', [WorkAttendanceController::class, 'mark'])->name('attendance.mark')->middleware('permission:hr.attendance.manage');
        Route::post('/attendance/order', [WorkAttendanceController::class, 'order'])->name('attendance.order')->middleware($work);

        if ($trade === Trades::FACTORY) {
            Route::get('/makers/{run}', [WorkEntryController::class, 'makers'])->name('makers')->middleware($work);
            Route::post('/makers/{run}', [WorkEntryController::class, 'makersSave'])->name('makers.save')->middleware($work);
        }
    });

    foreach (array_slice(Route::getRoutes()->getRoutes(), $before) as $route) {
        $route->defaults('trade', $trade);
    }
}
