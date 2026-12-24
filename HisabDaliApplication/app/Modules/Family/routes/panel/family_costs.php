<?php

// M53.02 Costs of a family (/panel/family_costs, names panel.family_costs.*). Added by hand (batch 32). What each reader sees is asked by
// Support\FamilyRights inside, because two of the four levels hold the same keys. Loaded by routes/panel.php inside its group. Only while M53 is on.

use App\Modules\Family\Controllers\FamilyCostController;
use App\Modules\Family\Controllers\FamilyShareController;
use Illuminate\Support\Facades\Route;

Route::prefix('family_costs')->name('family_costs.')->middleware(['module:M53', 'permission:home.family.spend.view'])->group(function () {
    Route::controller(FamilyCostController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/print', 'paper')->name('print');
        Route::get('/export', 'export')->name('export');

        Route::middleware('permission:home.family.spend.record')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/give', 'give')->name('give');
            Route::post('/give', 'saveGive')->name('give.store');
            Route::get('/{voucher}/edit', 'edit')->name('edit')->whereUuid('voucher');
            Route::put('/{voucher}', 'update')->name('update')->whereUuid('voucher');
            Route::post('/{voucher}/undo', 'undo')->name('undo')->whereUuid('voucher');
        });

        Route::middleware('permission:home.family.spend.manage')->group(function () {
            Route::get('/marks', 'marks')->name('marks');
            Route::post('/marks', 'saveMarks')->name('marks.store');
        });
    });

    Route::controller(FamilyShareController::class)->middleware('permission:home.family.member.manage')->group(function () {
        Route::get('/shares', 'edit')->name('shares');
        Route::put('/shares', 'update')->name('shares.update');
    });
});
