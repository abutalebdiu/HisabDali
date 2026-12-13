<?php

// M13.02 Daily cashbook (SRS R1 Part 4b M13.02, PG-A48 → account, PG-W17).
// Written by hand (a read-only page, no CRUD). Loaded by routes/panel.php:
// URL /panel/cashbook?account=…&date=… (day) or ?view=range&from=…&to=… (range),
// route name panel.cashbook.index.

use App\Modules\Cashbook\Controllers\CashbookController;
use Illuminate\Support\Facades\Route;

Route::get('/cashbook', [CashbookController::class, 'index'])->name('cashbook.index')->middleware('permission:core.ledger.ledger.view');
