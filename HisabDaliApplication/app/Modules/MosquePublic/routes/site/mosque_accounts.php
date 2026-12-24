<?php

// M48.06 The accounts of a mosque by month, behind its QR code. Added by hand (batch 30). Loaded by routes/site.php: URL
// /q/{token}/accounts and /q/{token}/accounts/2026-11; route names qr.accounts and qr.accounts.month. Nobody signs in; limited for each
// network address like the page of the code. Whether anything is shown: Support\PublicPage.

use App\Modules\MosquePublic\Controllers\PublicAccountsController;
use Illuminate\Support\Facades\Route;

Route::prefix('q/{token}/accounts')->name('qr.accounts')->where(['token' => '[a-z0-9]{12,40}', 'month' => '20\d{2}-(?:0[1-9]|1[0-2])'])
    ->middleware('throttle:'.(int) config('hisabdali.mosque_public.web_per_minute', 60).',1,qr-accounts')->controller(PublicAccountsController::class)->group(function () {
        Route::get('/', 'show')->name('');
        Route::get('/{month}', 'show')->name('.month');
    });
