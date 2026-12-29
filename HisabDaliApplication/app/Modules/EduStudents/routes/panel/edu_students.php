<?php

// M73.01, M74.02 Students, guardians and consents of a school or madrasa (/panel/school_students, names panel.school_students.*) and of a
// coaching centre (/panel/coaching_students, panel.coaching_students.*): the same pages, the house is a default of each route. The list began
// with "php artisan hisab:crud edu_students". Who writes sees too: both keys. A name typed into the search is posted, never put into an
// address, and what was typed never stands readable in the session
// (SealsNames). Loaded by routes/panel.php inside its group. Added by hand (batch 43).

use App\Modules\EduStudents\Controllers\EduChangeController;
use App\Modules\EduStudents\Controllers\EduListController;
use App\Modules\EduStudents\Controllers\EduStudentController;
use App\Modules\EduStudents\Middleware\SealsNames;
use App\Modules\EduStudents\Support\Houses;
use Illuminate\Support\Facades\Route;

foreach (Houses::keys() as $house) {
    $name = $house.'_students';
    $before = count(Route::getRoutes()->getRoutes());

    Route::prefix($name)->name($name.'.')->middleware(['module:'.Houses::get($house)['module'], 'permission:'.Houses::key($house, 'student.view'), SealsNames::class])->whereUuid(['student', 'group'])->group(function () use ($house) {
        Route::get('/', [EduStudentController::class, 'index'])->name('index');
        Route::post('/search', [EduStudentController::class, 'search'])->name('search');
        Route::get('/print', [EduListController::class, 'paper'])->name('print');
        Route::get('/consent', [EduListController::class, 'consent'])->name('consent');
        Route::get('/{student}', [EduStudentController::class, 'show'])->name('show');

        Route::middleware('permission:'.Houses::key($house, 'student.manage'))->group(function () use ($house) {
            Route::get('/create', [EduStudentController::class, 'create'])->name('create');
            Route::post('/', [EduStudentController::class, 'store'])->name('store');
            Route::get('/{student}/edit', [EduStudentController::class, 'edit'])->name('edit');
            Route::put('/{student}', [EduStudentController::class, 'update'])->name('update');
            // A tutor has a handful of students, each written together with the place (EduTutor).
            if ($house !== Houses::TUTOR) {
                Route::get('/many', [EduListController::class, 'many'])->name('many');
                Route::post('/many', [EduListController::class, 'storeMany'])->name('many.store');
            }

            Route::get('/names', [EduListController::class, 'names'])->name('names');
            Route::put('/names', [EduListController::class, 'saveNames'])->name('names.save');

            foreach (['move', 'leave', 'back', 'guardian', 'consents', 'wipe'] as $step) {
                Route::get('/{student}/'.$step, [EduChangeController::class, $step])->name($step);
                Route::post('/{student}/'.$step, [EduChangeController::class, $step.'Save'])->name($step.'.save');
            }

            if ($house === Houses::SCHOOL) {
                Route::get('/up', [EduListController::class, 'up'])->name('up');
                Route::post('/up', [EduListController::class, 'saveUp'])->name('up.save');
            } else {
                Route::get('/{student}/join', [EduChangeController::class, 'join'])->name('join');
                Route::post('/{student}/join', [EduChangeController::class, 'joinSave'])->name('join.save');
                Route::post('/{student}/part', [EduChangeController::class, 'partSave'])->name('part.save');
            }
        });
    });

    foreach (array_slice(Route::getRoutes()->getRoutes(), $before) as $route) {
        $route->defaults('house', $house);
    }
}
