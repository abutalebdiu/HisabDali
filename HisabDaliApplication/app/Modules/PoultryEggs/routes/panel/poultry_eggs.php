<?php

// M57.04 Eggs of a poultry farm (/panel/poultry_eggs, names panel.poultry_eggs.*). Loaded by routes/panel.php inside its group. Added by hand (batch 35).

use App\Modules\PoultryEggs\Controllers\PoultryEggController;
use Illuminate\Support\Facades\Route;

Route::prefix('poultry_eggs')->name('poultry_eggs.')->middleware(['module:M57', 'permission:agri.livestock.unit.view'])->controller(PoultryEggController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/days', 'days')->name('days');
    Route::post('/', 'store')->name('store')->middleware('permission:agri.livestock.record.create');
    // Broken and counted needs the records, eaten and given the money: the controller looks at which.
    Route::post('/gone', 'goneStore')->name('gone')->middleware('permission:agri.livestock.record.create,agri.livestock.money.create');
    Route::post('/gone/{move}/cancel', 'cancel')->name('gone.cancel')->whereUuid('move')->middleware('permission:agri.livestock.record.cancel');
});
