<?php

// M25.07 The app's version check, signed-in twin (added by hand).
// Loaded by routes/panel.php inside its group: URL /panel/app-version, route name
// panel.app_version_check, needs a signed-in member with a business open.
// The SRS endpoint GET /app/version is public (FR-M25.07-02: an app that must update may not
// be signed in); the lead adds it to routes/web.php with the same controller (SHARED CHANGES).

use App\Modules\AppVersions\Controllers\AppVersionCheckController;
use Illuminate\Support\Facades\Route;

Route::get('app-version', AppVersionCheckController::class)->name('app_version_check');
