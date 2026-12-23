<?php

// M44.05 Costs and profit of the groups of a travel agency, and a group that is cancelled (/panel/travel_costs). Added by hand (batch 28).
// Loaded by routes/panel.php inside its group. Only while M44 is on for the business.

use App\Modules\TravelCosts\Controllers\GroupCancelController;
use App\Modules\TravelCosts\Controllers\TravelCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('travel_costs')->name('travel_costs.')->middleware(['module:M44', 'permission:service.travel.cost.view'])->group(function () {
    Route::controller(TravelCostController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/report', 'report')->name('report');
        Route::get('/suppliers', 'suppliers')->name('suppliers');
        Route::get('/groups/{travelGroup}', 'show')->name('show')->whereUuid('travelGroup');
        Route::get('/costs/{travelCost}', 'cost')->name('cost')->whereUuid('travelCost');

        Route::middleware('permission:service.travel.cost.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/groups/{travelGroup}/plan', 'plan')->name('plan')->whereUuid('travelGroup');
        });

        Route::middleware('permission:service.travel.cost.manage')->group(function () {
            Route::post('/costs/{travelCost}/back', 'back')->name('back')->whereUuid('travelCost');
            Route::post('/costs/{travelCost}/reverse', 'reverse')->name('reverse')->whereUuid('travelCost');
            Route::post('/backs/{travelCostBack}/undo', 'undo')->name('undo')->whereUuid('travelCostBack');
        });
    });

    // A group that does not travel after all: each step asks for the right it needs anywhere else too.
    Route::prefix('groups/{travelGroup}/cancel')->controller(GroupCancelController::class)->middleware('permission:service.travel.cost.manage')->whereUuid('travelGroup')->group(function () {
        Route::get('/', 'show')->name('cancel');
        Route::post('/bookings', 'bookings')->name('cancel.bookings')->middleware('permission:service.travel.booking.cancel');
        Route::post('/money', 'money')->name('cancel.money')->middleware('permission:service.travel.money.manage');
        Route::post('/group', 'group')->name('cancel.group')->middleware('permission:service.travel.package.manage');
    });
});
