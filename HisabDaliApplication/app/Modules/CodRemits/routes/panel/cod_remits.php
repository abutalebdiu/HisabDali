<?php

// M18.07 Money carriers hand over, checked against what they should. Added by hand (batch 16). Loaded by routes/panel.php
// inside its group: URL /panel/cod_remits, route names panel.cod_remits.*; confirming and taking back write the books and
// need a right of their own; needs M15 on.

use App\Modules\CodRemits\Controllers\CodRemitController;
use Illuminate\Support\Facades\Route;

Route::prefix('cod_remits')->name('cod_remits.')->middleware(['module:M15', 'permission:commerce.seller.remit.view'])->controller(CodRemitController::class)->whereUuid('codRemit')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/csv', 'whoCsv')->name('who_csv');
    Route::get('/{codRemit}', 'show')->name('show');
    Route::get('/{codRemit}/print', 'print')->name('print');
    Route::get('/{codRemit}/csv', 'csv')->name('csv');

    Route::middleware('permission:commerce.seller.remit.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::put('/{codRemit}', 'update')->name('update');
        Route::delete('/{codRemit}', 'destroy')->name('destroy');
    });
    Route::post('/{codRemit}/take_back', 'takeBack')->name('take_back')->middleware('permission:commerce.seller.remit.confirm');
});
