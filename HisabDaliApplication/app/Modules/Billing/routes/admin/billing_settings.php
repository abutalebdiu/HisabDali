<?php

// M32.09 Fee system settings (platform admin). Added by hand (a settings page, like admin.settings.shop).
// Loaded by routes/admin.php inside its group: URL /admin/billing/settings, route names admin.billing_settings.*.
// Permission keys come from BillingAdminKeys (stand-ins until admin.billing.* keys exist; SRS platform.billing.settings.update).

use App\Modules\Billing\Controllers\FeeSettingsController;
use App\Modules\Billing\Support\BillingAdminKeys;
use Illuminate\Support\Facades\Route;

Route::prefix('billing/settings')->name('billing_settings.')->controller(FeeSettingsController::class)->group(function () {
    Route::get('/', 'edit')->name('edit')->middleware('permission:'.BillingAdminKeys::VIEW);
    Route::put('/', 'update')->name('update')->middleware('permission:'.BillingAdminKeys::SETTINGS_UPDATE);
});
