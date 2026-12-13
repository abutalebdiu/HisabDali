<?php

// M13.04 Receivables and payables "পাওনা-দেনা" (PG-W17). Read only.
// Loaded by routes/panel.php: URL /panel/dues, route names panel.dues.*.

use App\Modules\Receivables\Controllers\DuesController;
use Illuminate\Support\Facades\Route;

Route::prefix('dues')->name('dues.')->controller(DuesController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:core.ledger.dues.view');
    Route::get('/{party}', 'show')->name('show')->whereUuid('party')->middleware('permission:core.ledger.dues.view');
});
