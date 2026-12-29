<?php

// M73.02, M74.02 Fees of students of a school or madrasa (/panel/school_fees, /panel/school_fee_heads) and of a coaching centre (/panel/coaching_fees,
// /panel/coaching_fee_heads): the same pages, names panel.school_fees.* and so on; the house is a default of each route. Loaded by routes/panel.php inside
// its group. A sum is only for who has fee.view. The routes of the fee heads started from "php artisan hisab:crud edu_fee_heads". Added by hand (batch 43).

use App\Modules\EduFees\Controllers\EduAskController;
use App\Modules\EduFees\Controllers\EduFeeController;
use App\Modules\EduFees\Controllers\EduFeeHeadController;
use App\Modules\EduFees\Controllers\EduReceiptController;
use App\Modules\EduFees\Controllers\EduStudentFeeController;
use App\Modules\EduStudents\Support\Houses;
use Illuminate\Support\Facades\Route;

foreach (Houses::keys() as $house) {
    $h = Houses::get($house);
    $before = count(Route::getRoutes()->getRoutes());

    Route::middleware('module:'.$h['module'])->whereUuid(['party', 'student', 'receipt', 'charge', 'term', 'head'])->group(function () use ($house) {
        Route::prefix($house.'_fees')->name($house.'_fees.')->middleware('permission:'.Houses::key($house, 'fee.view'))->group(function () use ($house) {
            Route::get('/', [EduFeeController::class, 'index'])->name('index');
            // Posted, so that no name of a child stands in an address.
            Route::post('/find', [EduFeeController::class, 'find'])->name('find');
            Route::get('/dues', [EduFeeController::class, 'dues'])->name('dues');
            Route::get('/dues/print', [EduFeeController::class, 'duesPaper'])->name('dues.print');
            Route::get('/ahead', [EduFeeController::class, 'ahead'])->name('ahead');
            Route::get('/students/{student}', [EduStudentFeeController::class, 'show'])->name('student');
            Route::get('/receipts', [EduReceiptController::class, 'index'])->name('receipts');
            Route::get('/receipts/{receipt}', [EduReceiptController::class, 'show'])->name('receipt');
            Route::get('/receipts/{receipt}/print', [EduReceiptController::class, 'paper'])->name('receipt.print');

            Route::middleware('permission:'.Houses::key($house, 'fee.take'))->group(function () {
                Route::get('/take/{party}', [EduReceiptController::class, 'create'])->name('take');
                Route::post('/take/{party}', [EduReceiptController::class, 'store'])->name('take.store');
            });

            Route::middleware('permission:'.Houses::key($house, 'fee.manage'))->group(function () use ($house) {
                Route::post('/receipts/{receipt}/undo', [EduReceiptController::class, 'undo'])->name('receipt.undo');
                Route::get('/month', [EduAskController::class, 'month'])->name('month');
                Route::post('/month', [EduAskController::class, 'openMonth'])->name('month.open');
                Route::post('/month/back', [EduAskController::class, 'monthBack'])->name('month.back');
                Route::get('/ask', [EduAskController::class, 'create'])->name('ask');
                Route::post('/ask', [EduAskController::class, 'store'])->name('ask.store');
                Route::post('/ask/back', [EduAskController::class, 'back'])->name('ask.back');

                // A tutor has a fee date for each place (EduTutor), and his months come by themselves.
                if ($house !== Houses::TUTOR) {
                    Route::get('/settings', [EduFeeController::class, 'settings'])->name('settings');
                    Route::put('/settings', [EduFeeController::class, 'updateSettings'])->name('settings.update');
                }

                Route::post('/students/{student}/terms', [EduStudentFeeController::class, 'addTerm'])->name('term.store');
                Route::post('/students/{student}/terms/{term}/end', [EduStudentFeeController::class, 'endTerm'])->name('term.end');
                Route::post('/students/{student}/opening', [EduStudentFeeController::class, 'opening'])->name('opening');
                Route::post('/rows/{charge}/let_off', [EduStudentFeeController::class, 'letOff'])->name('let_off');
                Route::post('/rows/{charge}/let_off/back', [EduStudentFeeController::class, 'letOffBack'])->name('let_off.back');
                Route::post('/rows/{charge}/change', [EduStudentFeeController::class, 'change'])->name('change');
            });
        });

        Route::prefix($house.'_fee_heads')->name($house.'_fee_heads.')->middleware('permission:'.Houses::key($house, 'fee.manage'))->group(function () {
            Route::get('/', [EduFeeHeadController::class, 'index'])->name('index');
            Route::get('/create', [EduFeeHeadController::class, 'create'])->name('create');
            Route::post('/', [EduFeeHeadController::class, 'store'])->name('store');
            Route::get('/{head}/edit', [EduFeeHeadController::class, 'edit'])->name('edit');
            Route::put('/{head}', [EduFeeHeadController::class, 'update'])->name('update');
            Route::delete('/{head}', [EduFeeHeadController::class, 'destroy'])->name('destroy');
        });
    });

    foreach (array_slice(Route::getRoutes()->getRoutes(), $before) as $route) {
        $route->defaults('house', $house);
    }
}
