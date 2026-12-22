<?php

// M17.07, M24.07 Online orders of every shop for the admin. Added by hand (batch 13; all orders, one order, CSV and calling off in
// batch 15). Loaded by routes/admin.php (Modules::routeFiles) inside its group: URL /admin/shop_orders, route names admin.shop_orders.*.

use App\Modules\ShopOrders\Controllers\AdminOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('shop_orders')->name('shop_orders.')->controller(AdminOrderController::class)->where(['sellerOrder' => 'SO-[0-9]{2}-[0-9]{6,10}'])->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.shop_order.view');
    Route::get('/csv', 'export')->name('export')->middleware('permission:admin.shop_order.view');
    Route::get('/{sellerOrder}', 'show')->name('show')->middleware('permission:admin.shop_order.view');
    Route::post('/{sellerOrder}/cancel', 'callOff')->name('call_off')->middleware('permission:admin.shop_order.cancel');
});
