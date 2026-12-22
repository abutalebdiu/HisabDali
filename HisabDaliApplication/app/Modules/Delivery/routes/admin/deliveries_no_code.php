<?php

// M19.02 Orders finished without the buyer's code; only to look at. Added by hand (batch 14). Loaded by routes/admin.php
// (Modules::routeFiles) inside its group: URL /admin/deliveries_no_code, route name admin.deliveries_no_code.index.

use App\Modules\Delivery\Controllers\NoCodeController;
use Illuminate\Support\Facades\Route;

Route::get('/deliveries_no_code', [NoCodeController::class, 'index'])->name('deliveries_no_code.index')->middleware('permission:admin.delivery.view');
