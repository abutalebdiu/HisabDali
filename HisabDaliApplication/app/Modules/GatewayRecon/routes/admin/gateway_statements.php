<?php

// M18.06 Statements of the payment companies. Added by hand (batch 16). Loaded by routes/admin.php inside its group:
// URL /admin/gateway_statements, route names admin.gateway_statements.*.

use App\Modules\GatewayRecon\Controllers\GatewayStatementController;
use Illuminate\Support\Facades\Route;

Route::prefix('gateway_statements')->name('gateway_statements.')->controller(GatewayStatementController::class)->middleware('permission:admin.online_payment.view')->whereUuid(['statement', 'line'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{statement}', 'show')->name('show');
    Route::middleware('permission:admin.gateway_statement.settle')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::post('/{statement}/look', 'look')->name('look');
        Route::post('/{statement}/close', 'close')->name('close');
        Route::post('/{statement}/lines/{line}/note', 'note')->name('note');
        Route::delete('/{statement}', 'destroy')->name('destroy');
    });
});
