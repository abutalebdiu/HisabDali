<?php

// M82.05 Bills of a restaurant. Added by hand (batch 46). Loaded by routes/panel.php inside its group: /panel/rest_bills, names
// panel.rest_bills.*. The money is a sale of the counter (M14), on in every restaurant. Orders are found inside the open business.
//
//   route('panel.rest_bills.create', $order)               the bill of an order (all that is open)
//   route('panel.rest_bills.create', [$order, 'split' => 1])  some plates of it
//   POST route('panel.rest_bills.quick')                   the form of a new parcel: order, slip and bill in one press

use App\Modules\RestBills\Controllers\RestBillController;
use Illuminate\Support\Facades\Route;

Route::prefix('rest_bills')->name('rest_bills.')->middleware(['module:M82', 'permission:service.restaurant.bill.record'])->controller(RestBillController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/quick', 'quick')->name('quick')->middleware('permission:service.restaurant.order.record');
    Route::get('/new/{rest_order}', 'create')->name('create')->whereUuid('rest_order');
    Route::post('/new/{rest_order}', 'store')->name('store')->whereUuid('rest_order');
    // Before paying: the draft for the table.
    Route::post('/new/{rest_order}/draft', 'draft')->name('draft')->whereUuid('rest_order');
    Route::get('/new/{rest_order}/draft', 'draftAgain')->name('draft_again')->whereUuid('rest_order');
    Route::get('/{rest_bill}', 'show')->name('show')->whereUuid('rest_bill');
    Route::get('/{rest_bill}/receipt', 'receipt')->name('receipt')->whereUuid('rest_bill');
    Route::post('/{rest_bill}/undo', 'undo')->name('undo')->whereUuid('rest_bill')->middleware('permission:service.restaurant.bill.manage');
});
