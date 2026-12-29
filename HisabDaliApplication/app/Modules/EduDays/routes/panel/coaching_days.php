<?php

// M74.03 Attendance of a coaching centre (/panel/coaching_days, panel.coaching_days.*): the lessons of a day, who came, the sheet of a month, an SMS to
// guardians. The house is a default of each route. Written by hand (batch 44): the lessons come out of the timetable, there is no list to add rows to.
// What was typed never stands readable in the session (SealsNames). Loaded by routes/panel.php inside its group. Only while M74 is on.

use App\Modules\EduDays\Controllers\PresenceController;
use App\Modules\EduDays\Controllers\SheetController;
use App\Modules\EduDays\Controllers\TellController;
use App\Modules\EduStudents\Middleware\SealsNames;
use Illuminate\Support\Facades\Route;

$before = count(Route::getRoutes()->getRoutes());

Route::prefix('coaching_days')->name('coaching_days.')->middleware(['module:M74', 'permission:education.coaching.presence.view', SealsNames::class])->whereUuid('session')->group(function () {
    Route::get('/', [PresenceController::class, 'index'])->name('index');
    Route::get('/lesson', [PresenceController::class, 'lesson'])->name('lesson');
    Route::get('/sheet', [SheetController::class, 'index'])->name('sheet');
    Route::get('/sheet/print', [SheetController::class, 'paper'])->name('sheet.print');
    Route::get('/sheet/excel', [SheetController::class, 'excel'])->name('sheet.excel');

    Route::middleware('permission:education.coaching.presence.record')->group(function () {
        Route::post('/', [PresenceController::class, 'store'])->name('store');
        Route::get('/extra', [PresenceController::class, 'extra'])->name('extra');
        Route::post('/{session}/undo', [PresenceController::class, 'undo'])->name('undo');
    });

    Route::middleware('permission:education.coaching.message.send')->group(function () {
        Route::get('/{session}/tell', [TellController::class, 'look'])->name('tell');
        Route::post('/{session}/tell', [TellController::class, 'send'])->name('tell.send')->middleware('throttle:30,1');
    });
});

foreach (array_slice(Route::getRoutes()->getRoutes(), $before) as $route) {
    $route->defaults('house', 'coaching');
}
