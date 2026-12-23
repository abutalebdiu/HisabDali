<?php

// M45.01 Projects of a contractor and how far the work is. Added by hand (batch 28). Loaded by routes/panel.php:
// /panel/con_projects, names panel.con_projects.*; /panel/con_progress, names panel.con_progress.*.

use App\Modules\ConProjects\Controllers\ConProgressController;
use App\Modules\ConProjects\Controllers\ConProjectController;
use Illuminate\Support\Facades\Route;

Route::prefix('con_projects')->name('con_projects.')->middleware('module:M45')->group(function () {
    Route::middleware('permission:service.contractor.project.view')->group(function () {
        Route::get('/', [ConProjectController::class, 'index'])->name('index');
        Route::get('/{conProject}', [ConProjectController::class, 'show'])->name('show')->whereUuid('conProject');
    });

    Route::middleware('permission:service.contractor.project.manage')->group(function () {
        Route::get('/create', [ConProjectController::class, 'create'])->name('create');
        Route::post('/', [ConProjectController::class, 'store'])->name('store');
        Route::get('/settings', [ConProjectController::class, 'settings'])->name('settings');
        Route::put('/settings', [ConProjectController::class, 'saveSettings'])->name('settings.save');
        Route::get('/{conProject}/edit', [ConProjectController::class, 'edit'])->name('edit')->whereUuid('conProject');
        Route::put('/{conProject}', [ConProjectController::class, 'update'])->name('update')->whereUuid('conProject');
        Route::post('/{conProject}/move', [ConProjectController::class, 'move'])->name('move')->whereUuid('conProject');
        Route::post('/{conProject}/changes', [ConProjectController::class, 'addChange'])->name('changes.store')->whereUuid('conProject');
        Route::post('/{conProject}/changes/{conChange}/cancel', [ConProjectController::class, 'cancelChange'])->name('changes.cancel')->whereUuid(['conProject', 'conChange']);
    });
});

Route::prefix('con_progress')->name('con_progress.')->middleware(['module:M45', 'permission:service.contractor.project.view'])->group(function () {
    Route::get('/', [ConProgressController::class, 'index'])->name('index');
    Route::get('/{conProject}', [ConProgressController::class, 'show'])->name('show')->whereUuid('conProject');
    // Whoever may change projects, or looks after this site: checked in the controller.
    Route::post('/{conProject}', [ConProgressController::class, 'store'])->name('store')->whereUuid('conProject');
    Route::delete('/{conProject}/{conEntry}', [ConProgressController::class, 'destroy'])->name('destroy')->whereUuid(['conProject', 'conEntry']);
});
