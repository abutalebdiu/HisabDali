<?php

// M67.03 Orders for events (/panel/bake_orders). Started from "php artisan hisab:crud bake_orders", then hand-edited (batch 40). Bills and money keep the common keys beside the one of the orders; calling off and giving money back
// need the right to take back a collection too, so they stay with the manager. Loaded by routes/panel.php inside its group.

use App\Modules\BakeOrders\Controllers\BakeOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('bake_orders')->name('bake_orders.')->middleware('module:M67')->controller(BakeOrderController::class)->group(function () {
    $view = 'permission:commerce.bakery.order.view';
    $manage = 'permission:commerce.bakery.order.manage';

    Route::middleware($view)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/to-make', 'toMake')->name('to_make');
        Route::get('/report', 'report')->name('report');
        Route::get('/{order}', 'show')->name('show')->whereUuid('order');
        Route::get('/{order}/slip', 'slip')->name('slip')->whereUuid('order');
        Route::get('/{order}/kitchen', 'kitchen')->name('kitchen')->whereUuid('order');
    });

    Route::middleware([$view, $manage])->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::put('/{order}', 'update')->name('update')->whereUuid('order');
        Route::post('/{order}/resume', 'resume')->name('resume')->whereUuid('order');
        Route::get('/{order}/hand', 'handForm')->name('hand_form')->whereUuid('order')->middleware('permission:core.sales.sale.create');
        Route::post('/{order}/hand', 'hand')->name('hand')->whereUuid('order')->middleware('permission:core.sales.sale.create');
        Route::post('/{order}/money', 'money')->name('money')->whereUuid('order')->middleware('permission:core.sales.collection.create');
        Route::post('/{order}/off', 'off')->name('off')->whereUuid('order')->middleware('permission:core.sales.collection.reverse');
        Route::post('/{order}/settle', 'settle')->name('settle')->whereUuid('order')->middleware('permission:core.sales.collection.reverse');
    });
});
