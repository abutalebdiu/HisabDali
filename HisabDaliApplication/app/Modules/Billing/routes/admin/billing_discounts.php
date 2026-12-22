<?php

// M32.13 Discount for more than one business, and months paid at once (M32.11). Added by hand (a settings page).
// Loaded by routes/admin.php inside its group: URL /admin/billing/discounts, route names admin.billing_discounts.*.

use App\Modules\Billing\Controllers\DiscountSettingsController;
use App\Modules\Billing\Support\BillingAdminKeys;
use Illuminate\Support\Facades\Route;

Route::prefix('billing/discounts')->name('billing_discounts.')->controller(DiscountSettingsController::class)->group(function () {
    Route::get('/', 'edit')->name('edit')->middleware('permission:'.BillingAdminKeys::VIEW);
    Route::put('/', 'update')->name('update')->middleware('permission:'.BillingAdminKeys::SETTINGS_UPDATE);
});
