<?php

// M59.01 Lots of animals (/panel/fat_lots, route names panel.fat_lots.*). Generated with hisab:crud, changed by hand (batch 36):
// the rights of the animals (agri.livestock.*). Loaded by routes/panel.php inside its group. Only while M59 is on.

use App\Modules\FatCattle\Controllers\FatLotController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M59')->group(function () {
    Route::resource('fat_lots', FatLotController::class)->parameters(['fat_lots' => 'fatLot'])->whereUuid('fatLot')
        ->middlewareFor(['index', 'show'], 'permission:agri.livestock.unit.view')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:agri.livestock.unit.manage');
});
