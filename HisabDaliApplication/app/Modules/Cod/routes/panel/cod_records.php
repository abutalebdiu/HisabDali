<?php

// M18.01 Who has the money of online orders. Added by hand (batch 14). Loaded by routes/panel.php (Modules::routeFiles):
// URL /panel/seller/money, route name panel.cod_records.index; needs module M15 on.

use App\Modules\Cod\Controllers\CodRecordController;
use Illuminate\Support\Facades\Route;

Route::get('/seller/money', [CodRecordController::class, 'index'])->name('cod_records.index')->middleware(['module:M15', 'permission:commerce.seller.order.view']);
