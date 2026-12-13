<?php

// M41.03 "আজকের কাজ / সামনের কাজ" and plans and reminders. Written by hand.
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URLs /panel/tasks and /panel/schedules,
// route names panel.tasks.* and panel.schedules.*. Each schedule type has its own keys
// (crop_task → agri.crop_cycle.schedule.*, reminder → core.operation.reminder.*), checked in the controllers,
// because the permission middleware takes one key.

use App\Modules\Operations\Controllers\ScheduleController;
use App\Modules\Operations\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
Route::post('tasks/{occurrence}/skip', [TaskController::class, 'skip'])->name('tasks.skip')->whereUuid('occurrence');
Route::post('tasks/{occurrence}/done', [TaskController::class, 'done'])->name('tasks.done')->whereUuid('occurrence');

Route::resource('schedules', ScheduleController::class)->parameters(['schedules' => 'schedule'])->except(['destroy'])
    ->where(['schedule' => '[0-9a-fA-F-]{36}']);
Route::post('schedules/{schedule}/status', [ScheduleController::class, 'status'])->name('schedules.status')->whereUuid('schedule');
