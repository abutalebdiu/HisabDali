<?php

// M12.05 Discount report (who gave how much discount on sales, against each role's limit). Added by hand.
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URL /panel/discounts, route name
// panel.discounts.index. Anyone who may see sales may see their discounts (core.sales.sale.view).
// The role limits themselves are set by the owner on /panel/sales/settings (Sales module).

use App\Modules\Discounts\Controllers\DiscountReportController;
use Illuminate\Support\Facades\Route;

Route::get('/discounts', [DiscountReportController::class, 'index'])->name('discounts.index')->middleware('permission:core.sales.sale.view');
