<?php

// M13.19 Which scholar confirmed the method of zakat, and how a sheet starts. Added by hand (batch 26). Loaded by routes/admin.php inside its
// group: URL /admin/zakat/settings, route names admin.zakat.*. No sheet of anybody is shown to an admin.

use App\Modules\Zakat\Controllers\AdminZakatController;
use Illuminate\Support\Facades\Route;

Route::prefix('zakat')->name('zakat.')->controller(AdminZakatController::class)->group(function () {
    Route::get('/settings', 'edit')->name('settings')->middleware('permission:admin.settings.view');
    Route::put('/settings', 'update')->name('settings.save')->middleware('permission:admin.settings.update');
});
