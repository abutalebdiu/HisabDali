<?php

// M31.03 The modules of one business: the owner switches and sets them, a manager looks. Added by hand (batch 18, whole in batch 49).
// Loaded by routes/panel.php inside its group: URL /panel/modules, route names panel.modules.*.

use App\Modules\ModuleRegistry\Controllers\BusinessModuleController;
use Illuminate\Support\Facades\Route;

Route::prefix('modules')->name('modules.')->controller(BusinessModuleController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:core.registry.module.view,core.registry.module.update');

    Route::middleware('permission:core.registry.module.update')->where(['code' => 'M\d{2}'])->group(function () {
        // What comes along or goes away, before the press.
        Route::get('/{code}', 'ask')->name('ask');
        Route::put('/{code}', 'update')->name('update');
        Route::get('/{code}/settings', 'settings')->name('settings');
        Route::put('/{code}/settings', 'saveSettings')->name('settings.update');
    });
});
