<?php

// M13.06 Profit and loss and M33.02 profit by asset. Added by hand; read only.
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URL /panel/profit_loss, route names
// panel.profit_loss.*. The combined view needs no business key: it only shows figures of businesses where the
// person owns the business or holds core.ledger.profit.view there.

use App\Modules\ProfitLoss\Controllers\ProfitLossController;
use Illuminate\Support\Facades\Route;

Route::prefix('profit_loss')->name('profit_loss.')->controller(ProfitLossController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:core.ledger.profit.view');
    Route::get('/export', 'export')->name('export')->middleware('permission:core.ledger.profit.export');
    Route::get('/combined', 'combined')->name('combined');
    Route::get('/assets/{asset}', 'asset')->name('asset')->whereUuid('asset')->middleware('permission:core.ledger.profit.view');
});
