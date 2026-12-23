<?php

// M27.03 The checked store of farming knowledge. Added by hand (batch 25). Loaded by routes/admin.php (Modules::routeFiles)
// inside its group: URL /admin/farm_knowledge, route names admin.farm_knowledge.*.

use App\Modules\FarmKnowledge\Controllers\AdminKnowledgeController;
use App\Modules\FarmKnowledge\Controllers\AdminKnowledgeStateController;
use Illuminate\Support\Facades\Route;

Route::prefix('farm_knowledge')->name('farm_knowledge.')->group(function () {
    Route::middleware('permission:admin.farm_knowledge.view')->controller(AdminKnowledgeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/reports', 'reports')->name('reports');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{entry}', 'show')->whereUuid('entry')->name('show');
        Route::get('/{entry}/photos/{photo}', 'photo')->whereUuid(['entry', 'photo'])->name('photo');
    });

    Route::middleware('permission:admin.farm_knowledge.update')->group(function () {
        Route::controller(AdminKnowledgeController::class)->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{entry}/edit', 'edit')->whereUuid('entry')->name('edit');
            Route::put('/{entry}', 'update')->whereUuid('entry')->name('update');
            Route::delete('/{entry}', 'destroy')->whereUuid('entry')->name('destroy');
            Route::post('/{entry}/photos', 'addPhoto')->whereUuid('entry')->name('photos.store');
            Route::delete('/{entry}/photos/{photo}', 'removePhoto')->whereUuid(['entry', 'photo'])->name('photos.destroy');
            Route::patch('/reports/{report}', 'reportDone')->whereUuid('report')->name('reports.done');
        });
        Route::post('/{entry}/send', [AdminKnowledgeStateController::class, 'send'])->whereUuid('entry')->name('send');
        Route::post('/{entry}/version', [AdminKnowledgeStateController::class, 'version'])->whereUuid('entry')->name('version');
        // Whoever wrote it takes it back; giving it back to somebody else is for those who check (looked at in the controller).
        Route::post('/{entry}/back', [AdminKnowledgeStateController::class, 'back'])->whereUuid('entry')->name('back');
    });

    Route::middleware('permission:admin.farm_knowledge.approve')->group(function () {
        Route::post('/{entry}/publish', [AdminKnowledgeStateController::class, 'publish'])->whereUuid('entry')->name('publish');
        Route::post('/{entry}/recheck', [AdminKnowledgeStateController::class, 'recheck'])->whereUuid('entry')->name('recheck');
        Route::post('/{entry}/withdraw', [AdminKnowledgeStateController::class, 'withdraw'])->whereUuid('entry')->name('withdraw');
        Route::put('/settings', [AdminKnowledgeController::class, 'saveSettings'])->name('settings.save');
    });
});
