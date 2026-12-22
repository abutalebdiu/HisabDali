<?php

// M18.07 Which carriers keep sellers' money too long or give less. Added by hand (batch 16). Loaded by routes/admin.php inside
// its group: URL /admin/cod_remits, route names admin.cod_remits.*; the days need admin.settings.update.

use App\Modules\CodRemits\Controllers\AdminCodRemitController;
use Illuminate\Support\Facades\Route;

Route::prefix('cod_remits')->name('cod_remits.')->controller(AdminCodRemitController::class)->middleware('permission:admin.cod_remit.view')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/settings', 'settings')->name('settings');
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
});
