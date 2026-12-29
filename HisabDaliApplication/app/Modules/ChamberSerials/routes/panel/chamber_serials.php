<?php

// M76.01 Serials of a chamber (/panel/chamber_serials, names panel.chamber_serials.*): the queue of the day, booking for later days, who comes again, the
// screen of the waiting room, the list of the day on paper, and SMS by hand. A process, so by hand (batch 44). A typed name never stands readable in the
// session (SealsNames of EduStudents). Loaded by routes/panel.php inside its group.

use App\Modules\ChamberSerials\Controllers\ChamberSerialController;
use App\Modules\ChamberSerials\Controllers\SerialSmsController;
use App\Modules\EduStudents\Middleware\SealsNames;
use Illuminate\Support\Facades\Route;

Route::prefix('chamber_serials')->name('chamber_serials.')->middleware(['module:M76', 'permission:health.chamber.serial.view', SealsNames::class])->whereUuid('serial')->group(function () {
    Route::controller(ChamberSerialController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/book', 'book')->name('book');
        Route::get('/coming', 'coming')->name('coming');
        Route::get('/screen', 'screen')->name('screen');
        Route::get('/print', 'paper')->name('print');
        Route::get('/{serial}', 'show')->name('show');

        Route::middleware('permission:health.chamber.serial.record')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('/next', 'next')->name('next');
            Route::post('/{serial}/step', 'step')->name('step');
            Route::post('/{serial}/undo', 'undo')->name('undo');
            Route::post('/{serial}/cancel', 'cancel')->name('cancel');
            Route::post('/{serial}/move', 'move')->name('move');
            Route::post('/{serial}/again', 'again')->name('again');
        });
    });

    Route::controller(SerialSmsController::class)->middleware('permission:health.chamber.message.send')->group(function () {
        Route::get('/{serial}/sms', 'look')->name('sms');
        Route::post('/{serial}/sms', 'send')->name('sms.send');
    });
});
