<?php

// M69.03 May hotels keep the number and picture of a guest's identity paper (/admin/hotel_papers). Added by hand (batch 41). Loaded by routes/admin.php inside its
// group. Super, operations and support look; only super writes (admin.hotel_paper.update), and PaperGates asks that again.

use App\Modules\HotelGuests\Controllers\HotelPaperGateController;
use Illuminate\Support\Facades\Route;

Route::prefix('hotel_papers')->name('hotel_papers.')->controller(HotelPaperGateController::class)->group(function () {
    Route::get('/', 'index')->middleware('permission:admin.hotel_paper.view')->name('index');
    Route::middleware('permission:admin.hotel_paper.update')->group(function () {
        Route::post('/', 'open')->name('open');
        Route::post('/{gate}/shut', 'shut')->whereUuid('gate')->name('shut');
    });
});
