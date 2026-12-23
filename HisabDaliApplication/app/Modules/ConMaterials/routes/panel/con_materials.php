<?php

// M45.04 Materials of the sites (/panel/con_materials). Added by hand (batch 28). Loaded by routes/panel.php inside its group:
// names panel.con_materials.*. Only while M45 is on for the business.
//
//   route('panel.con_materials.site', $project)                                      what is on a site, and "used today"
//   route('panel.con_materials.create', ['kind' => 'send', 'project' => $id])        send, back or move goods

use App\Modules\ConMaterials\Controllers\MaterialPaperController;
use App\Modules\ConMaterials\Controllers\SiteMaterialController;
use Illuminate\Support\Facades\Route;

Route::prefix('con_materials')->name('con_materials.')->middleware(['module:M45', 'permission:service.contractor.material.view'])->group(function () {
    Route::get('/', [SiteMaterialController::class, 'index'])->name('index');
    Route::get('/items', [SiteMaterialController::class, 'items'])->name('items');
    Route::get('/papers', [MaterialPaperController::class, 'index'])->name('papers.index');

    Route::middleware('permission:service.contractor.material.record')->group(function () {
        Route::get('/create', [MaterialPaperController::class, 'create'])->name('create');
        Route::post('/', [MaterialPaperController::class, 'store'])->name('store');
        Route::post('/sites/{project}/use', [SiteMaterialController::class, 'use'])->name('use')->whereUuid('project');
        Route::post('/sites/{project}/buy', [SiteMaterialController::class, 'buy'])->name('buy')->whereUuid('project')->middleware('permission:core.purchase.purchase.create');
        Route::get('/sites/{project}/count', [SiteMaterialController::class, 'counting'])->name('count')->whereUuid('project');
        Route::post('/sites/{project}/count', [SiteMaterialController::class, 'count'])->name('count.save')->whereUuid('project');
    });

    Route::get('/sites/{project}', [SiteMaterialController::class, 'site'])->name('site')->whereUuid('project');
    Route::get('/sites/{project}/items/{item}', [SiteMaterialController::class, 'register'])->name('register')->whereUuid(['project', 'item']);
    Route::get('/papers/{paper}', [MaterialPaperController::class, 'show'])->name('papers.show')->whereUuid('paper');
    Route::get('/papers/{paper}/print', [MaterialPaperController::class, 'print'])->name('papers.print')->whereUuid('paper');
    Route::post('/papers/{paper}/undo', [MaterialPaperController::class, 'undo'])->name('papers.undo')->whereUuid('paper')->middleware('permission:service.contractor.material.manage');
});
