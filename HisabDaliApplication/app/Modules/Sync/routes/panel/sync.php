<?php

// M25.05 pull and push contract, M31.04 sync API guard (added by hand; batch 8, Agent C).
// Loaded by routes/panel.php inside its group (auth + business): URLs
// /panel/api/sync/push, /panel/api/sync/pull, /panel/api/sync/status; route names
// panel.api_sync_push, panel.api_sync_pull, panel.api_sync_status. JSON only.
// SyncApiGuard checks the business named, core.sync, the device, the app build
// (push) and the rate limit; each op and each pulled entity is then checked for
// its own module and permission (SyncScope). No permission middleware: every
// member may sync what their role allows. See app/Modules/Sync/API.md.

use App\Modules\Sync\Controllers\SyncPullController;
use App\Modules\Sync\Controllers\SyncPushController;
use App\Modules\Sync\Controllers\SyncStatusController;
use App\Modules\Sync\Middleware\SyncApiGuard;
use Illuminate\Support\Facades\Route;

Route::post('api/sync/push', SyncPushController::class)->middleware(SyncApiGuard::class.':push')->name('api_sync_push');
Route::get('api/sync/pull', SyncPullController::class)->middleware(SyncApiGuard::class.':pull')->name('api_sync_pull');
Route::get('api/sync/status', SyncStatusController::class)->middleware(SyncApiGuard::class.':status')->name('api_sync_status');
