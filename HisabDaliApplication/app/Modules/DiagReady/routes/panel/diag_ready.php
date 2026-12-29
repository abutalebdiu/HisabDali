<?php

// M77.05 Papers of a diagnostic centre: ready, handed over, and the SMS (/panel/diag_ready, names panel.diag_ready.*). Which test somebody had can
// itself tell of an illness: everything stands behind bill.view, names behind patient.view. The rules of the SMS cost money and are for who has
// bill.manage. The house is a default of each route (ChamberPatients\Support\PatientHouses). Loaded by routes/panel.php inside its group. By hand
// (batch 45).

use App\Modules\DiagReady\Controllers\DiagReadyController;
use App\Modules\DiagReady\Controllers\PaperSmsController;
use Illuminate\Support\Facades\Route;

$before = count(Route::getRoutes()->getRoutes());

Route::prefix('diag_ready')->name('diag_ready.')->middleware(['module:M77', 'permission:health.diagnostic.bill.view'])->whereUuid('bill')->group(function () {
    Route::get('/', [DiagReadyController::class, 'index'])->name('index');

    Route::middleware('permission:health.diagnostic.ready.record')->controller(DiagReadyController::class)->group(function () {
        Route::post('/many', 'many')->name('many');
        Route::post('/{bill}/ready', 'mark')->name('mark');
        Route::post('/{bill}/not-ready', 'unmark')->name('unmark');
        Route::post('/{bill}/hand', 'hand')->name('hand');
        Route::post('/{bill}/back', 'undo')->name('undo');
    });

    Route::middleware('permission:health.diagnostic.message.send')->controller(PaperSmsController::class)->group(function () {
        Route::get('/{bill}/sms', 'look')->name('sms');
        Route::post('/{bill}/sms', 'send')->name('sms.send');
    });

    Route::middleware('permission:health.diagnostic.bill.manage')->controller(PaperSmsController::class)->group(function () {
        Route::get('/settings', 'settings')->name('settings');
        Route::put('/settings', 'save')->name('settings.save');
    });
});

foreach (array_slice(Route::getRoutes()->getRoutes(), $before) as $route) {
    $route->defaults('house', 'diagnostic');
}
