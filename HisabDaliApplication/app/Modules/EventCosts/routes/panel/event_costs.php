<?php

// M68.04 Costs of events (/panel/event_costs, names panel.event_costs.*). Loaded by routes/panel.php inside its group. Only while M68 is on.
// Who may only record sees the events and what he wrote himself. Added by hand (batch 40).

use App\Modules\EventCosts\Controllers\EventCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('event_costs')->name('event_costs.')->middleware('module:M68')->whereUuid(['event', 'voucher', 'eventHire'])->group(function () {
    Route::get('/report', [EventCostController::class, 'report'])->name('report')->middleware('permission:service.events.cost.view');

    Route::middleware('permission:service.events.cost.view,service.events.cost.record')->group(function () {
        Route::get('/', [EventCostController::class, 'index'])->name('index');
        Route::get('/events/{event}', [EventCostController::class, 'event'])->name('event');
        Route::get('/{voucher}', [EventCostController::class, 'show'])->name('show');
        Route::get('/{voucher}/receipt', [EventCostController::class, 'receipt'])->name('receipt');
    });

    Route::middleware('permission:service.events.cost.record')->group(function () {
        Route::get('/create', [EventCostController::class, 'create'])->name('create');
        Route::post('/', [EventCostController::class, 'store'])->name('store');
        Route::get('/use', [EventCostController::class, 'use'])->name('use');
        Route::post('/use', [EventCostController::class, 'storeUse'])->name('use.store');
        Route::get('/events/{event}/buy', [EventCostController::class, 'buy'])->name('buy');
        Route::post('/events/{event}/buy', [EventCostController::class, 'storeBuy'])->name('buy.store');
        Route::post('/events/{event}/buy/copy', [EventCostController::class, 'copyBuy'])->name('buy.copy');
        Route::post('/hires/{eventHire}', [EventCostController::class, 'hire'])->name('hire');
        Route::post('/{voucher}/undo', [EventCostController::class, 'undo'])->name('undo');
        Route::post('/{voucher}/back', [EventCostController::class, 'back'])->name('back');
    });
});
