<?php

// M24.09 All deliveries at a glance. Added by hand (batch 17). Loaded by routes/admin.php inside its group: URL /admin/delivery_desk,
// route names admin.delivery_desk.*. The agents' part also needs admin.agent.view (checked in the controller).

use App\Modules\DeliveryDesk\Controllers\DeliveryDeskController;
use Illuminate\Support\Facades\Route;

Route::prefix('delivery_desk')->name('delivery_desk.')->middleware('permission:admin.courier.view')->controller(DeliveryDeskController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/couriers', 'couriers')->name('couriers');
    Route::get('/couriers.csv', 'csv')->name('csv');
    Route::get('/agents', 'agents')->name('agents');
});
