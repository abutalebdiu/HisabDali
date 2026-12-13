<?php

// M07.02 Wage register and week grid (PG-W08, FR-M07.02-12). Written by hand.
// Loaded by routes/panel.php: URL /panel/wage-register, route name panel.wage_register.index.

use App\Modules\Labour\Controllers\WageRegisterController;
use App\Modules\Labour\Support\RequireModule;
use Illuminate\Support\Facades\Route;

Route::get('/wage-register', [WageRegisterController::class, 'index'])
    ->name('wage_register.index')
    ->middleware([RequireModule::class.':M07', 'permission:agri.labor.wage.view']);
