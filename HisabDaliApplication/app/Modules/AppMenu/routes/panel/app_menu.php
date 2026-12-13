<?php

// M31.05 The app's menu and screen list (added by hand).
// Loaded by routes/panel.php inside its group: URL /panel/api/menu, route name
// panel.api_menu, needs a signed-in member with a business open. Every member may
// read it: the answer holds only the entries their own permissions allow.

use App\Modules\AppMenu\Controllers\MenuController;
use Illuminate\Support\Facades\Route;

Route::get('api/menu', MenuController::class)->name('api_menu');
