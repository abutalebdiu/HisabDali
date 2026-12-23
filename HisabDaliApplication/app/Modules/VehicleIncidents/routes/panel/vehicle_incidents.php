<?php

// M37.06 Accidents and fines of vehicles. Added by hand (batch 24). Loaded by routes/panel.php inside its group: /panel/vehicle_incidents.
// Only while M37 is on for the business (/panel/modules).

use App\Modules\VehicleIncidents\Controllers\IncidentController;
use App\Modules\VehicleIncidents\Controllers\IncidentMoneyController;
use App\Modules\VehicleIncidents\Controllers\IncidentPhotoController;
use Illuminate\Support\Facades\Route;

Route::prefix('vehicle_incidents')->name('vehicle_incidents.')->middleware(['module:M37', 'permission:transport.vehicle.incident.view'])->group(function () {
    Route::get('/', [IncidentController::class, 'index'])->name('index');
    Route::get('/sums', [IncidentController::class, 'sums'])->name('sums');
    Route::get('/{incident}', [IncidentController::class, 'show'])->name('show')->whereUuid('incident');
    // A counter of its own, as a page shows several of them. Pictures of papers need incident.manage (checked in the controller).
    Route::get('/{incident}/photos/{photo}', [IncidentPhotoController::class, 'show'])->name('photo')->whereUuid(['incident', 'photo'])->middleware('throttle:240,1,incident-photos');
    // A driver's part needs incident.charge, everything else incident.manage (checked in the controller).
    Route::post('/{incident}/money/{money}/reverse', [IncidentMoneyController::class, 'reverse'])->name('money.reverse')->whereUuid(['incident', 'money']);
    Route::post('/{incident}/share', [IncidentMoneyController::class, 'share'])->name('share')->whereUuid('incident')->middleware('permission:transport.vehicle.incident.charge');

    Route::middleware('permission:transport.vehicle.incident.manage')->group(function () {
        Route::get('/create', [IncidentController::class, 'create'])->name('create');
        Route::post('/', [IncidentController::class, 'store'])->name('store');
        Route::get('/{incident}/edit', [IncidentController::class, 'edit'])->name('edit')->whereUuid('incident');
        Route::put('/{incident}', [IncidentController::class, 'update'])->name('update')->whereUuid('incident');
        Route::post('/{incident}/settle', [IncidentController::class, 'settle'])->name('settle')->whereUuid('incident');
        Route::post('/{incident}/reopen', [IncidentController::class, 'reopen'])->name('reopen')->whereUuid('incident');
        Route::post('/{incident}/cancel', [IncidentController::class, 'cancel'])->name('cancel')->whereUuid('incident');
        Route::post('/{incident}/cost', [IncidentMoneyController::class, 'cost'])->name('cost')->whereUuid('incident');
        Route::post('/{incident}/recovery', [IncidentMoneyController::class, 'recovery'])->name('recovery')->whereUuid('incident');
        Route::post('/{incident}/photos', [IncidentPhotoController::class, 'store'])->name('photos')->whereUuid('incident')->middleware('throttle:30,1,incident-photo-add');
        Route::delete('/{incident}/photos/{photo}', [IncidentPhotoController::class, 'destroy'])->name('photo.remove')->whereUuid(['incident', 'photo']);
    });
});
