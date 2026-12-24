<?php

// M50.04 Big repairs of a building (/panel/building_works, names panel.building_works.*) and M51.03 projects and events of a club
// (/panel/club_programs, names panel.club_programs.*): the same pages twice, each with its own module and permissions.
// Loaded by routes/panel.php inside its group. Added by hand (batch 31).

use App\Modules\CommunityWorks\Controllers\WorkController;
use App\Modules\CommunityWorks\Support\Works;
use Illuminate\Support\Facades\Route;

foreach (Works::TYPES as [$module, $key, $name]) {
    Route::prefix($name)->name($name.'.')->middleware(['module:'.$module, 'permission:'.$key.'.view'])->whereUuid(['work', 'voucher'])->controller(WorkController::class)->group(function () use ($key) {
        Route::get('/', 'index')->name('index');
        Route::get('/report', 'report')->name('report');

        Route::middleware('permission:'.$key.'.record')->group(function () {
            Route::get('/{work}/cost', 'cost')->name('cost');
            Route::post('/{work}/cost', 'storeCost')->name('cost.store');
        });

        Route::middleware('permission:'.$key.'.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{work}/edit', 'edit')->name('edit');
            Route::put('/{work}', 'update')->name('update');
            Route::post('/{work}/move', 'move')->name('move');
            Route::post('/{work}/cost/{voucher}/undo', 'undo')->name('cost.undo');
        });

        Route::get('/{work}', 'show')->name('show');
        Route::get('/{work}/print', 'paper')->name('print');
    });
}
