<?php

// M58.05 Bills of milk customers (/panel/milk_bills, names panel.milk_bills.*): seen with milk.view, made with milk.manage, taken back
// with the key of taking back a sale of the farm. Loaded by routes/panel.php inside its group. Added by hand (batch 36).

use App\Modules\MilkBills\Controllers\MilkBillController;
use Illuminate\Support\Facades\Route;

Route::prefix('milk_bills')->name('milk_bills.')->middleware(['module:M58', 'permission:agri.livestock.milk.view'])->whereUuid('bill')->controller(MilkBillController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/print', 'all')->name('all');
    Route::get('/create', 'create')->name('create')->middleware('permission:agri.livestock.milk.manage');
    Route::post('/', 'store')->name('store')->middleware('permission:agri.livestock.milk.manage');
    Route::get('/{bill}', 'show')->name('show');
    Route::get('/{bill}/print', 'paper')->name('print');
    Route::post('/{bill}/undo', 'undo')->name('undo')->middleware('permission:agri.livestock.money.reverse');
});
