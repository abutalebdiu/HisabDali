<?php

// M47.01 Clients and projects of a freelancer. Added by hand (batch 29). Loaded by routes/panel.php:
// /panel/free_clients, names panel.free_clients.*; /panel/free_projects, names panel.free_projects.*.

use App\Modules\FreeProjects\Controllers\FreeClientController;
use App\Modules\FreeProjects\Controllers\FreeMilestoneController;
use App\Modules\FreeProjects\Controllers\FreeProjectController;
use Illuminate\Support\Facades\Route;

Route::prefix('free_clients')->name('free_clients.')->middleware('module:M47')->group(function () {
    Route::middleware('permission:service.freelance.project.manage')->group(function () {
        Route::get('/create', [FreeClientController::class, 'create'])->name('create');
        Route::post('/', [FreeClientController::class, 'store'])->name('store');
        Route::get('/{freeParty}/edit', [FreeClientController::class, 'edit'])->name('edit')->whereUuid('freeParty');
        Route::put('/{freeParty}', [FreeClientController::class, 'update'])->name('update')->whereUuid('freeParty');
    });

    Route::middleware('permission:service.freelance.project.view')->group(function () {
        Route::get('/', [FreeClientController::class, 'index'])->name('index');
        Route::get('/{freeParty}', [FreeClientController::class, 'show'])->name('show')->whereUuid('freeParty');
    });
});

Route::prefix('free_projects')->name('free_projects.')->middleware('module:M47')->group(function () {
    Route::middleware('permission:service.freelance.project.view')->group(function () {
        Route::get('/', [FreeProjectController::class, 'index'])->name('index');
        Route::get('/{freeProject}', [FreeProjectController::class, 'show'])->name('show')->whereUuid('freeProject');
    });

    Route::middleware(['permission:service.freelance.project.view', 'permission:service.freelance.invoice.create'])->group(function () {
        Route::get('/{freeProject}/bill', [FreeProjectController::class, 'bill'])->name('bill')->whereUuid('freeProject');
        Route::post('/{freeProject}/bill', [FreeProjectController::class, 'makeBill'])->name('bill.store')->whereUuid('freeProject');
    });

    Route::middleware('permission:service.freelance.project.manage')->group(function () {
        Route::get('/create', [FreeProjectController::class, 'create'])->name('create');
        Route::post('/', [FreeProjectController::class, 'store'])->name('store');
        Route::get('/settings', [FreeProjectController::class, 'settings'])->name('settings');
        Route::put('/settings', [FreeProjectController::class, 'saveSettings'])->name('settings.save');
        Route::get('/{freeProject}/edit', [FreeProjectController::class, 'edit'])->name('edit')->whereUuid('freeProject');
        Route::put('/{freeProject}', [FreeProjectController::class, 'update'])->name('update')->whereUuid('freeProject');
        Route::post('/{freeProject}/move', [FreeProjectController::class, 'move'])->name('move')->whereUuid('freeProject');
        Route::post('/{freeProject}/price', [FreeProjectController::class, 'reprice'])->name('price')->whereUuid('freeProject');
        Route::post('/{freeProject}/milestones', [FreeMilestoneController::class, 'store'])->name('milestones.store')->whereUuid('freeProject');
        Route::put('/{freeProject}/milestones/{freeMilestone}', [FreeMilestoneController::class, 'update'])->name('milestones.update')->whereUuid(['freeProject', 'freeMilestone']);
        Route::post('/{freeProject}/milestones/{freeMilestone}/done', [FreeMilestoneController::class, 'done'])->name('milestones.done')->whereUuid(['freeProject', 'freeMilestone']);
        Route::delete('/{freeProject}/milestones/{freeMilestone}', [FreeMilestoneController::class, 'destroy'])->name('milestones.destroy')->whereUuid(['freeProject', 'freeMilestone']);
    });
});
