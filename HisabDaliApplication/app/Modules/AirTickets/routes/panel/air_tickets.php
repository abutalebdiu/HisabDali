<?php

// M44.04 Air tickets of a travel agency. Added by hand (batch 27). Loaded by routes/panel.php inside its group:
// /panel/air_tickets, names panel.air_tickets.*. Only while M44 is on for the business. What an airline takes and what is earned: only with service.travel.ticket.cost.

use App\Modules\AirTickets\Controllers\AirTicketController;
use App\Modules\AirTickets\Controllers\TicketChangeController;
use App\Modules\AirTickets\Controllers\TicketSupplierController;
use Illuminate\Support\Facades\Route;

Route::prefix('air_tickets')->name('air_tickets.')->middleware(['module:M44', 'permission:service.travel.ticket.view'])->group(function () {
    Route::get('/', [AirTicketController::class, 'index'])->name('index');

    Route::middleware('permission:service.travel.ticket.create')->group(function () {
        Route::get('/create', [AirTicketController::class, 'create'])->name('create');
        Route::post('/', [AirTicketController::class, 'store'])->name('store');
        Route::post('/more', [AirTicketController::class, 'more'])->name('more');
    });

    Route::middleware('permission:service.travel.ticket.cost')->group(function () {
        Route::get('/suppliers', [TicketSupplierController::class, 'index'])->name('suppliers');
        Route::get('/suppliers/{party}', [TicketSupplierController::class, 'show'])->name('supplier')->whereUuid('party');
        Route::get('/report', [TicketSupplierController::class, 'report'])->name('report');
        Route::post('/suppliers/{party}/match', [TicketSupplierController::class, 'match'])->name('match')->whereUuid('party')->middleware('permission:service.travel.ticket.create');
    });

    Route::middleware('permission:service.travel.ticket.manage')->group(function () {
        Route::post('/tickets/{air_ticket}/void', [TicketChangeController::class, 'void'])->name('void')->whereUuid('air_ticket');
        Route::get('/tickets/{air_ticket}/refund', [TicketChangeController::class, 'refund'])->name('refund')->whereUuid('air_ticket');
        Route::post('/tickets/{air_ticket}/refund', [TicketChangeController::class, 'storeRefund'])->name('refund.store')->whereUuid('air_ticket');
        Route::get('/tickets/{air_ticket}/change', [TicketChangeController::class, 'change'])->name('change')->whereUuid('air_ticket');
        Route::post('/tickets/{air_ticket}/change', [TicketChangeController::class, 'storeChange'])->name('change.store')->whereUuid('air_ticket');
        Route::post('/events/{air_ticket_event}/undo', [TicketChangeController::class, 'undo'])->name('undo')->whereUuid('air_ticket_event');
    });

    Route::get('/{air_ticket_sale}', [AirTicketController::class, 'show'])->name('show')->whereUuid('air_ticket_sale');
    Route::get('/{air_ticket_sale}/print', [AirTicketController::class, 'print'])->name('print')->whereUuid('air_ticket_sale');
});
