<?php

// M75.03 The book of days taught of a private tutor (/panel/tutor_days, panel.tutor_days.*). The house is a default of each route. Written by hand
// (batch 44): the lessons come out of the timetable. Loaded by routes/panel.php inside its group. Only while M75 is on.

use App\Modules\EduDays\Controllers\TutorDayController;
use Illuminate\Support\Facades\Route;

$before = count(Route::getRoutes()->getRoutes());

Route::prefix('tutor_days')->name('tutor_days.')->middleware(['module:M75', 'permission:education.tutor.lesson.view'])->whereUuid('session')->group(function () {
    Route::get('/', [TutorDayController::class, 'index'])->name('index');
    Route::get('/month', [TutorDayController::class, 'month'])->name('month');
    Route::get('/month/print', [TutorDayController::class, 'paper'])->name('month.print');

    Route::middleware('permission:education.tutor.lesson.record')->group(function () {
        Route::post('/', [TutorDayController::class, 'store'])->name('store');
        Route::post('/{session}/undo', [TutorDayController::class, 'undo'])->name('undo');
    });
});

foreach (array_slice(Route::getRoutes()->getRoutes(), $before) as $route) {
    $route->defaults('house', 'tutor');
}
