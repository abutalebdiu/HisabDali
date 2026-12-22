<?php

// M17.05 The buyer's invoice of one seller's part of an order. Added by hand (batch 13). Loaded by routes/site.php; whose
// order it is is decided by OrderAccess (the signed-in buyer, or the browser it was placed in), anyone else gets 404.

use App\Modules\ShopOrders\Controllers\InvoiceController;
use Illuminate\Support\Facades\Route;

Route::get('/shop/orders/{number}/{part}/invoice', [InvoiceController::class, 'buyer'])
    ->where(['number' => '[A-Za-z0-9-]{4,30}', 'part' => '[A-Za-z0-9-]{4,30}'])->name('shop.order.invoice');
