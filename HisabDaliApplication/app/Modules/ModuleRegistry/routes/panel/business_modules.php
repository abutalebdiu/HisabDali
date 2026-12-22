<?php

// Extra parts of the software of one business, the owner's own switch. Added by hand (batch 18); the whole of M31.03 is still to come.
// Loaded by routes/panel.php inside its group: URL /panel/modules, route names panel.modules.*.

use App\Modules\ModuleRegistry\Controllers\BusinessModuleController;
use Illuminate\Support\Facades\Route;

Route::prefix('modules')->name('modules.')->middleware('permission:core.registry.module.update')->controller(BusinessModuleController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('/{code}', 'update')->name('update')->where('code', 'M\d{2}');
});
