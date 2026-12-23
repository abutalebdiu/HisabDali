<?php

// M45.03 Attendance, wages and gangs of a contractor. Added by hand (batch 28). Loaded by routes/panel.php inside its group:
// /panel/con_labour, names panel.con_labour.*. Only while M45 is on for the business.

use App\Modules\ConLabour\Controllers\GangJobController;
use App\Modules\ConLabour\Controllers\LabourController;
use App\Modules\ConLabour\Controllers\LabourReportController;
use App\Modules\ConLabour\Controllers\LabourWorkerController;
use App\Modules\ConLabour\Controllers\WagePayController;
use Illuminate\Support\Facades\Route;

Route::prefix('con_labour')->name('con_labour.')->middleware(['module:M45', 'permission:service.contractor.labour.view'])->group(function () {
    Route::get('/', [LabourController::class, 'index'])->name('index');
    Route::get('/day/{project}/{day}', [LabourController::class, 'day'])->name('day')->whereUuid('project')->where('day', '\d{4}-\d{2}-\d{2}');
    Route::get('/workers', [LabourWorkerController::class, 'index'])->name('workers');
    Route::get('/workers/{worker}', [LabourWorkerController::class, 'show'])->name('worker')->whereUuid('worker');
    Route::get('/jobs', [GangJobController::class, 'index'])->name('jobs');
    Route::get('/jobs/{job}', [GangJobController::class, 'show'])->name('job')->whereUuid('job');
    Route::get('/payments', [WagePayController::class, 'index'])->name('payments');
    Route::get('/payments/{run}', [WagePayController::class, 'show'])->name('payment')->whereUuid('run');
    Route::get('/report', [LabourReportController::class, 'report'])->name('report');
    Route::get('/paper', [LabourReportController::class, 'paper'])->name('paper');

    Route::middleware('permission:service.contractor.labour.record')->group(function () {
        Route::get('/sheet', [LabourController::class, 'sheet'])->name('sheet');
        Route::post('/sheet', [LabourController::class, 'store'])->name('sheet.store');
        Route::post('/jobs/{job}/work', [GangJobController::class, 'work'])->name('job.work')->whereUuid('job');
    });

    Route::middleware('permission:service.contractor.labour.pay')->group(function () {
        Route::get('/pay', [WagePayController::class, 'create'])->name('pay');
        Route::post('/pay', [WagePayController::class, 'store'])->name('pay.store');
        // Batch 29: money before the work.
        Route::post('/workers/{worker}/advance', [LabourWorkerController::class, 'advance'])->name('worker.advance')->whereUuid('worker');
        Route::post('/workers/{worker}/advance_back', [LabourWorkerController::class, 'advanceBack'])->name('worker.advance_back')->whereUuid('worker');
    });

    Route::middleware('permission:service.contractor.labour.manage')->group(function () {
        Route::get('/rows/{attendance}', [LabourController::class, 'edit'])->name('row')->whereUuid('attendance');
        Route::put('/rows/{attendance}', [LabourController::class, 'update'])->name('row.update')->whereUuid('attendance');
        Route::post('/rows/{attendance}/cancel', [LabourController::class, 'cancel'])->name('row.cancel')->whereUuid('attendance');
        Route::post('/workers', [LabourWorkerController::class, 'store'])->name('worker.store');
        Route::put('/workers/{worker}', [LabourWorkerController::class, 'update'])->name('worker.update')->whereUuid('worker');
        Route::post('/workers/{worker}/rates', [LabourWorkerController::class, 'rate'])->name('worker.rate')->whereUuid('worker');
        Route::post('/workers/{worker}/away', [LabourWorkerController::class, 'away'])->name('worker.away')->whereUuid('worker');
        Route::get('/jobs/create', [GangJobController::class, 'create'])->name('job.create');
        Route::post('/jobs', [GangJobController::class, 'store'])->name('job.store');
        Route::post('/jobs/{job}/state', [GangJobController::class, 'state'])->name('job.state')->whereUuid('job');
        Route::post('/payments/{run}/undo', [WagePayController::class, 'undoAll'])->name('payment.undo')->whereUuid('run');
        Route::post('/advances/{advance}/undo', [LabourWorkerController::class, 'advanceUndo'])->name('advance.undo')->whereUuid('advance');
        Route::post('/wages/{payment}/undo', [WagePayController::class, 'undo'])->name('wage.undo')->whereUuid('payment');
    });
});
