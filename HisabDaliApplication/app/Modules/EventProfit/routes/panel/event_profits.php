<?php

// M68.06 Profit and loss of events (/panel/event_profits, names panel.event_profits.*). Loaded by routes/panel.php inside its group. Only while
// M68 is on, and only for who may see what an event left over. Added by hand (batch 41).

use App\Modules\EventProfit\Controllers\EventProfitController;
use Illuminate\Support\Facades\Route;

Route::prefix('event_profits')->name('event_profits.')->middleware(['module:M68', 'permission:service.events.profit.view'])->controller(EventProfitController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{event}', 'show')->name('show')->whereUuid('event');
});
