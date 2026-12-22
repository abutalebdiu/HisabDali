<?php

// M19.06, M19.07 Delivery agents on the seller's side. Added by hand (batch 17). Loaded by routes/panel.php inside its group: an
// order is offered from its own page (panel.order_agent.*), money and fees are at /panel/agent_money (panel.agent_money.*). The
// money has the rights of money from couriers (commerce.seller.remit.*).

use App\Modules\Agents\Controllers\OrderAgentController;
use App\Modules\Agents\Controllers\SellerAgentMoneyController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller_orders/{sellerOrder}/agent')->name('order_agent.')->whereUuid('sellerOrder')->middleware(['module:M15', 'permission:commerce.seller.order.view'])->controller(OrderAgentController::class)->group(function () {
    Route::get('/photo/{job}', 'photo')->name('photo')->whereUuid('job');
    Route::middleware('permission:commerce.seller.order.update')->group(function () {
        Route::post('/', 'offer')->name('offer');
        Route::post('/withdraw', 'withdraw')->name('withdraw');
        Route::post('/code', 'code')->name('code');
    });
});

Route::prefix('agent_money')->name('agent_money.')->middleware(['module:M15', 'permission:commerce.seller.remit.view'])->controller(SellerAgentMoneyController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{settlement}', 'show')->name('show')->whereUuid('settlement');
    Route::middleware('permission:commerce.seller.remit.confirm')->group(function () {
        Route::put('/set-off', 'setOff')->name('set_off');
        Route::get('/receive/{agent}', 'receiveForm')->name('receive')->whereUuid('agent');
        Route::post('/receive/{agent}', 'receive')->name('receive.store')->whereUuid('agent');
        Route::get('/fees/{agent}', 'feesForm')->name('fees')->whereUuid('agent');
        Route::post('/fees/{agent}', 'fees')->name('fees.store')->whereUuid('agent');
        Route::post('/{settlement}/confirm', 'confirm')->name('confirm')->whereUuid('settlement');
        Route::post('/{settlement}/refuse', 'refuse')->name('refuse')->whereUuid('settlement');
        Route::post('/{settlement}/withdraw', 'withdraw')->name('withdraw')->whereUuid('settlement');
    });
});
