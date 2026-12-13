<?php

// M03.07 Propose a new village, panel side. Added by hand (moved from the generated admin CRUD).
// Loaded by routes/panel.php: URL /panel/village-proposals, route names panel.village_proposals.*.
// Any member of the open business may propose (SRS M03.07 §7: any signed-in user); the key is the
// one every role holds (core.business.profile.view).

use App\Modules\Villages\Controllers\VillageProposalController;
use Illuminate\Support\Facades\Route;

Route::prefix('village-proposals')->name('village_proposals.')->controller(VillageProposalController::class)
    ->middleware('permission:core.business.profile.view')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
    });
