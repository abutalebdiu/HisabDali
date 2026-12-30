<?php

// M07.03 Wages owed and advances of workers. Written by hand (batch 50). Loaded by routes/panel.php: URL /panel/wage-advances, route names
// panel.wage_advances.*. An advance is a voucher: no edit and no delete, it is taken back with a reason (FR-M07.03-11).

use App\Modules\Labour\Controllers\WageAdvanceController;
use App\Modules\Labour\Support\RequireModule;
use Illuminate\Support\Facades\Route;

Route::prefix('wage-advances')->name('wage_advances.')->middleware(RequireModule::class.':M07')->controller(WageAdvanceController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:agri.labor.wage.view');
    Route::middleware('permission:agri.labor.wage.export')->group(function () {
        Route::get('/paper', 'paper')->name('paper');
        Route::get('/csv', 'csv')->name('csv');
    });
    Route::middleware('permission:agri.labor.advance.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/back', 'back')->name('back');
        Route::post('/back', 'backStore')->name('back.store');
    });
    Route::middleware('permission:agri.labor.wage.pay')->group(function () {
        Route::get('/settle/{worker}', 'settle')->name('settle')->whereUuid('worker');
        Route::post('/settle/{worker}', 'settleStore')->name('settle.store')->whereUuid('worker');
    });
    Route::get('/{voucher}', 'show')->name('show')->whereUuid('voucher')->middleware('permission:agri.labor.wage.view');
    Route::post('/{voucher}/reverse', 'reverse')->name('reverse')->whereUuid('voucher')->middleware('permission:agri.labor.advance.reverse');
});
