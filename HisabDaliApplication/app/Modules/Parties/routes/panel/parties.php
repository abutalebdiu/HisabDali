<?php

use App\Modules\Parties\Controllers\PartyController;
use Illuminate\Support\Facades\Route;

// M10.01 Parties and dues. URL /panel/parties, route names panel.parties.*.
Route::prefix('parties')->name('parties.')->group(function () {
    Route::get('/', [PartyController::class, 'index'])->name('index')->middleware('permission:core.party.party.view');
    Route::get('/create', [PartyController::class, 'create'])->name('create')->middleware('permission:core.party.party.create');
    Route::post('/', [PartyController::class, 'store'])->name('store')->middleware('permission:core.party.party.create');
    Route::get('/{party}', [PartyController::class, 'show'])->name('show')->middleware('permission:core.party.party.view');
    Route::get('/{party}/edit', [PartyController::class, 'edit'])->name('edit')->middleware('permission:core.party.party.update');
    Route::put('/{party}', [PartyController::class, 'update'])->name('update')->middleware('permission:core.party.party.update');
    Route::post('/{party}/archive', [PartyController::class, 'archive'])->name('archive')->middleware('permission:core.party.party.update');
    Route::post('/{party}/restore', [PartyController::class, 'restore'])->name('restore')->middleware('permission:core.party.party.update');
    Route::delete('/{party}', [PartyController::class, 'destroy'])->name('destroy')->middleware('permission:core.party.party.delete');
});
