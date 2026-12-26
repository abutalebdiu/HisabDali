<?php

// M57.03, M58.04 Vaccines and medicine of a poultry or dairy farm (/panel/care_plans): what is due, writing that it was given, and the plans.
// The plans began as "php artisan hisab:crud care_plans"; the rest was added by hand (batch 35). Loaded by routes/panel.php inside its group.

use App\Modules\CarePlans\Controllers\CarePlanController;
use App\Modules\CarePlans\Controllers\CareTaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('care_plans')->name('care_plans.')->middleware(['module:M57,M58,M59', 'permission:agri.livestock.plan.view'])->group(function () {
    Route::controller(CareTaskController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/of/{key}', 'of')->name('of')->where('key', '[ub]-[0-9a-f-]{36}');
        Route::get('/of/{key}/print', 'paper')->name('paper')->where('key', '[ub]-[0-9a-f-]{36}');
        Route::get('/tasks/{careTask}', 'show')->name('tasks.show')->whereUuid('careTask');

        Route::middleware('permission:agri.livestock.record.create')->group(function () {
            Route::get('/give', 'giveForm')->name('give');
            Route::post('/give', 'give')->name('give.store');
        });
        // Days of a treatment are written by whoever treats; a plan by whoever plans.
        Route::middleware('permission:agri.livestock.plan.manage,agri.livestock.record.create')->group(function () {
            Route::get('/tasks/create', 'create')->name('tasks.create');
            Route::post('/tasks', 'store')->name('tasks.store');
        });
        Route::middleware('permission:agri.livestock.plan.manage')->group(function () {
            Route::get('/start', 'startForm')->name('start');
            Route::post('/start', 'start')->name('start.store');
            Route::post('/tasks/{careTask}/move', 'move')->name('tasks.move')->whereUuid('careTask');
            Route::post('/tasks/{careTask}/drop', 'drop')->name('tasks.drop')->whereUuid('careTask');
            Route::post('/tasks/{careTask}/restore', 'restore')->name('tasks.restore')->whereUuid('careTask');
        });
        Route::post('/tasks/{careTask}/undo', 'undo')->name('tasks.undo')->whereUuid('careTask')->middleware('permission:agri.livestock.record.cancel');
    });

    Route::resource('plans', CarePlanController::class)->parameters(['plans' => 'carePlan'])->whereUuid('carePlan')->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:agri.livestock.plan.manage');
});
