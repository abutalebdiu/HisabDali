<?php

// M60.05 (feed shop) and M61.05 (rice mill, cold storage), M72.05 (brick kiln, batch 43), a vet clinic (M78, batch 45), a fish farm and hatchery (M85, batch 47): the usual papers over Documents. URL /panel/licences, names panel.licences.*.
// Loaded by routes/panel.php inside its group. Written by hand (batch 37).

use App\Modules\Licences\Controllers\LicenceController;
use Illuminate\Support\Facades\Route;

Route::prefix('licences')->name('licences.')->controller(LicenceController::class)->middleware('module:M60,M61,M72,M78,M83,M85')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:core.document.document.view');
    Route::put('/{kind}', 'need')->name('need')->middleware('permission:core.document.document.update')->where('kind', '[a-z_]{1,40}');
});
