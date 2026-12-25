<?php

// M55.05 Advances of tenants and the last account (/panel/rent_advances, names panel.rent_advances.*). Loaded by routes/panel.php inside its group. Only while M55 is on. Added by hand (batch 34).

use App\Modules\RentAdvances\Controllers\RentAdvanceController;
use Illuminate\Support\Facades\Route;

Route::prefix('rent_advances')->name('rent_advances.')->middleware(['module:M55', 'permission:home.rent.advance.view'])->whereUuid(['tenancy', 'entry'])->controller(RentAdvanceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/print', 'sheet')->name('print');
    Route::get('/{tenancy}', 'show')->name('show');
    Route::get('/{tenancy}/settle', 'settle')->name('settle');
    Route::get('/{tenancy}/settle/print', 'paper')->name('settle.print');
    Route::get('/receipt/{entry}', 'receipt')->name('receipt');

    Route::middleware('permission:home.rent.advance.manage')->group(function () {
        Route::post('/{tenancy}/take', 'take')->name('take');
        Route::post('/{tenancy}/back', 'back')->name('back');
        Route::post('/{tenancy}/use', 'using')->name('use');
        Route::post('/{tenancy}/start', 'start')->name('start');
        Route::post('/{tenancy}/settle', 'storeSettle')->name('settle.store');
        Route::post('/{tenancy}/carry', 'carry')->name('carry');
        Route::get('/undo/{entry}', 'undo')->name('undo');
        Route::post('/undo/{entry}', 'storeUndo')->name('undo.store');
    });
});
