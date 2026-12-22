<?php

// M20.02 Disputes at HisabDali. Added by hand (batch 16). Loaded by routes/admin.php inside its group: URL /admin/disputes, route
// names admin.disputes.*. A decision about goods needs admin.dispute.decide, one about money admin.dispute.money: the
// controller looks at which it is. The time limits need admin.settings.update.

use App\Modules\Disputes\Controllers\AdminDisputeController;
use Illuminate\Support\Facades\Route;

Route::prefix('disputes')->name('disputes.')->controller(AdminDisputeController::class)->middleware('permission:admin.dispute.view')
    ->where(['dispute' => 'DS-[0-9]{2}-[0-9]{6,10}', 'complaint' => 'CT-[0-9]{2}-[0-9]{6,10}'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
        Route::post('/from/{complaint}', 'open')->name('open')->middleware('permission:admin.dispute.decide');
        Route::get('/{dispute}', 'show')->name('show');
        Route::get('/{dispute}/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');
        Route::post('/{dispute}/write', 'write')->name('write');
        Route::post('/{dispute}/decide', 'decide')->name('decide');
        Route::post('/{dispute}/check', 'check')->name('check')->middleware('permission:admin.dispute.money');
    });
