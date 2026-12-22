<?php

// M19.05 Delivery agents at HisabDali. Added by hand (batch 17). Loaded by routes/admin.php inside its group: URL
// /admin/delivery_agents, route names admin.delivery_agents.*. NID pictures and numbers only for whoever decides; each opening is audited.

use App\Modules\Agents\Controllers\DeliveryAgentController;
use Illuminate\Support\Facades\Route;

Route::prefix('delivery_agents')->name('delivery_agents.')->controller(DeliveryAgentController::class)->group(function () {
    Route::middleware('permission:admin.agent.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{agent}', 'show')->name('show')->whereUuid('agent');
        // A bookmark or refresh of the page with the whole number shows the masked one.
        Route::get('/{agent}/reveal', 'show')->whereUuid('agent');
    });
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
    Route::middleware('permission:admin.agent.decide')->whereUuid('agent')->group(function () {
        Route::post('/{agent}/approve', 'approve')->name('approve');
        Route::post('/{agent}/decide', 'decide')->name('decide');
        Route::post('/{agent}/reveal', 'reveal')->name('reveal')->middleware('throttle:20,1');
        Route::get('/{agent}/jobs/{job}/photo', 'photo')->name('photo')->whereUuid('job');
        Route::get('/{agent}/papers/{kind}', 'paper')->name('paper')->whereIn('kind', ['photo', 'nid_front', 'nid_back']);
    });
});
