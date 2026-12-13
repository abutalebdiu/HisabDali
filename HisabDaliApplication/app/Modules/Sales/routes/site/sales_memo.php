<?php

// M12.04 Shared memo. Added by hand. Loaded by routes/site.php (Modules::routeFiles('site')):
// URL /memo/{voucher}?signature=..., route name sales.memo_public. Only a link made by
// "লিংক তৈরি করুন" on the memo works (signed, expires after sales.memo.link_days days).

use App\Modules\Sales\Controllers\MemoController;
use App\Modules\Sales\Support\SalesSettings;
use Illuminate\Support\Facades\Route;

Route::get('/memo/{voucher}', [MemoController::class, 'shared'])
    ->whereUuid('voucher')
    ->middleware(['signed', 'throttle:'.(int) SalesSettings::get('memo.web_rate_per_minute').',1'])
    ->name('sales.memo_public');
