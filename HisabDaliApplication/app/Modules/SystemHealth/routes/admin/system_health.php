<?php

// M26.03 PG-D23 "সিস্টেমের অবস্থা" (status, uptime and pilot tabs) and the alert settings. Added by hand.
// Loaded by routes/admin.php (Modules::routeFiles) inside its group: URL /admin/system-health,
// route names admin.system_health.index, admin.system_health.settings, admin.system_health.settings.update.
// Permission keys come from HealthAdminKeys (stand-ins until admin.monitoring.* exist; SHARED CHANGES).
// The public /health/live and /health/ready routes are in routes/web.php (SHARED CHANGES).

use App\Modules\SystemHealth\Controllers\MonitorSettingsController;
use App\Modules\SystemHealth\Controllers\SystemHealthController;
use App\Modules\SystemHealth\Support\HealthAdminKeys;
use Illuminate\Support\Facades\Route;

Route::prefix('system-health')->name('system_health.')->group(function () {
    Route::get('/', [SystemHealthController::class, 'index'])->name('index')->middleware('permission:'.HealthAdminKeys::MONITORING_VIEW);
    Route::get('/settings', [MonitorSettingsController::class, 'edit'])->name('settings')->middleware('permission:'.HealthAdminKeys::MONITORING_VIEW);
    Route::put('/settings', [MonitorSettingsController::class, 'update'])->name('settings.update')->middleware('permission:'.HealthAdminKeys::SETTINGS_UPDATE);
});
