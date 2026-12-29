<?php

// M70.05 Orders of buyers of a small factory (/panel/factory_buyers). Started from "php artisan hisab:crud factory_buyer_orders", then hand-edited (batch 42).
// Bills and money keep the common keys beside the one of the orders; calling off and giving money back need the right to take back a collection too; giving to
// production needs the key of production orders. Loaded by routes/panel.php inside its group.

use App\Modules\FactoryBuyers\Controllers\FactoryBuyerOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('factory_buyers')->name('factory_buyers.')->middleware('module:M70')->controller(FactoryBuyerOrderController::class)->whereUuid(['order', 'move'])->group(function () {
    $view = 'permission:commerce.factory.buyer.view';
    $manage = 'permission:commerce.factory.buyer.manage';

    Route::middleware($view)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/due', 'due')->name('due');
        Route::get('/to-make', 'toMake')->name('to_make');
        Route::get('/report', 'report')->name('report');
        Route::get('/{order}', 'show')->name('show');
        Route::get('/{order}/paper/{move}', 'paper')->name('paper');
    });

    Route::middleware([$view, $manage])->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::put('/{order}', 'update')->name('update');
        Route::post('/{order}/resume', 'resume')->name('resume');
        Route::post('/{order}/produce', 'produce')->name('produce')->middleware('permission:commerce.factory.order.record');
        Route::get('/{order}/hand', 'handForm')->name('hand_form')->middleware('permission:core.sales.sale.create');
        Route::post('/{order}/hand', 'hand')->name('hand')->middleware('permission:core.sales.sale.create');
        Route::post('/{order}/money', 'money')->name('money')->middleware('permission:core.sales.collection.create');
        Route::post('/{order}/off', 'off')->name('off')->middleware('permission:core.sales.collection.reverse');
        Route::post('/{order}/settle', 'settle')->name('settle')->middleware('permission:core.sales.collection.reverse');
    });
});
