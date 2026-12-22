<?php

// M17.05 The invoice of an online order for its seller: the same paper the buyer sees. Added by hand (batch 13). Loaded by
// routes/panel.php inside its group: /panel/seller_orders/{sellerOrder}/invoice, panel.seller_orders.invoice.

use App\Modules\ShopOrders\Controllers\InvoiceController;
use Illuminate\Support\Facades\Route;

Route::get('/seller_orders/{sellerOrder}/invoice', [InvoiceController::class, 'seller'])->whereUuid('sellerOrder')
    ->middleware(['module:M15', 'permission:commerce.seller.order.view'])->name('seller_orders.invoice');
