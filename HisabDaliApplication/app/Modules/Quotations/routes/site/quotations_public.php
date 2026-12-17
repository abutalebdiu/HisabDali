<?php

// M12.07 Shared quotation. Added by hand. Loaded by routes/site.php (Modules::routeFiles('site')):
// URL /quotation/{quotation}?signature=..., route name quotations.public. Only a link made by
// "লিংক তৈরি করুন" on the quotation works (signed, expires after quotations.link_days days).

use App\Modules\Quotations\Controllers\QuotationSendController;
use App\Modules\Quotations\Support\QuotationSettings;
use Illuminate\Support\Facades\Route;

Route::get('/quotation/{quotation}', [QuotationSendController::class, 'shared'])
    ->whereUuid('quotation')
    ->middleware(['signed', 'throttle:'.(int) QuotationSettings::get('web_rate_per_minute').',1'])
    ->name('quotations.public');
