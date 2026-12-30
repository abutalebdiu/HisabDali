<?php

// M85.03 The daily pages of a fish farm (/panel/fish_daily): the sheet of the evening, feed for several ponds, medicine, lime and fertiliser, sample
// weights, deaths, other costs, the report and the empty sheet. Loaded by routes/panel.php inside its group. Only while M85 is on. The keys are
// those of the records and the money of animals (M30.02). Written by hand (batch 47): the rows are records and vouchers, no list with a form.

use App\Modules\FishDaily\Controllers\FishCareController;
use App\Modules\FishDaily\Controllers\FishCostController;
use App\Modules\FishDaily\Controllers\FishDailyController;
use App\Modules\FishDaily\Controllers\FishDeathController;
use App\Modules\FishDaily\Controllers\FishReportController;
use App\Modules\FishDaily\Controllers\FishWeightController;
use Illuminate\Support\Facades\Route;

Route::prefix('fish_daily')->name('fish_daily.')->middleware(['module:M85', 'permission:agri.livestock.unit.view'])->whereUuid(['batch', 'cost', 'pond'])->group(function () {
    Route::get('/', [FishDailyController::class, 'index'])->name('index');
    Route::get('/care', [FishCareController::class, 'index'])->name('care');
    Route::get('/weights', [FishWeightController::class, 'index'])->name('weights');
    Route::get('/deaths', [FishDeathController::class, 'index'])->name('deaths');
    Route::get('/report', [FishReportController::class, 'index'])->name('report');
    Route::get('/{batch}/blank', [FishDailyController::class, 'blank'])->name('blank');
    Route::post('/choices', [FishDailyController::class, 'choices'])->name('choices')->middleware('permission:agri.livestock.unit.manage');

    Route::middleware('permission:agri.livestock.record.create')->group(function () {
        Route::post('/', [FishDailyController::class, 'store'])->name('store');
        Route::get('/together', [FishDailyController::class, 'together'])->name('together');
        Route::post('/together', [FishDailyController::class, 'togetherStore'])->name('together.store');
        Route::get('/care/create', [FishCareController::class, 'create'])->name('care.create');
        Route::post('/care', [FishCareController::class, 'store'])->name('care.store');
        Route::post('/care/{batch}/join', [FishCareController::class, 'join'])->name('care.join');
        Route::post('/care/{batch}/part', [FishCareController::class, 'part'])->name('care.part');
        Route::post('/ponds/{pond}/of_cycle', [FishCareController::class, 'said'])->name('care.said');
        Route::post('/weights', [FishWeightController::class, 'store'])->name('weights.store');
        Route::post('/deaths', [FishDeathController::class, 'store'])->name('deaths.store');
    });

    Route::prefix('costs')->name('costs')->controller(FishCostController::class)->middleware('permission:agri.livestock.money.create')->group(function () {
        Route::get('/', 'index');
        Route::get('/create', 'create')->name('.create');
        Route::post('/', 'store')->name('.store');
        Route::post('/{cost}/undo', 'undo')->name('.undo')->middleware('permission:agri.livestock.money.reverse');
    });
});
