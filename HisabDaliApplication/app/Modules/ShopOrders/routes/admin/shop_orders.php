<?php

// M17.07 Online orders of every shop for the admin, the late ones first; only to look at. Added by hand (batch 13). Loaded by
// routes/admin.php (Modules::routeFiles) inside its group: URL /admin/shop_orders, route names admin.shop_orders.*.

use App\Modules\ShopOrders\Controllers\AdminOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/shop_orders', [AdminOrderController::class, 'index'])->name('shop_orders.index')->middleware('permission:admin.shop_order.view');
