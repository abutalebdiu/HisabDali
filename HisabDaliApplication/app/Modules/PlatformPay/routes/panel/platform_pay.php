<?php

// M32.05 Paying HisabDali's own bills online. Added by hand (batch 16). Loaded by routes/panel.php inside its group:
// the button on a fee invoice, an SMS order and an AI credit order. A business in limited mode may use them
// (hisabdali.billing.limited_routes): that is how it works again. The company sends the browser back to shop.pay.back.

use App\Modules\AiCredits\Support\AiCreditKeys;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use App\Modules\PlatformPay\Controllers\PayOnlineController;
use Illuminate\Support\Facades\Route;

Route::controller(PayOnlineController::class)->middleware('throttle:'.(int) OnlinePaymentSettings::get('tries_per_minute').',1')->group(function () {
    Route::post('/subscription/invoices/{platformInvoice}/pay_online', 'invoice')->whereUuid('platformInvoice')->name('subscription.invoices.online')->middleware('permission:core.billing.subscription.update');
    Route::post('/sms_purchases/{smsOrder}/pay_online', 'sms')->whereUuid('smsOrder')->name('sms_purchases.online')->middleware('permission:core.billing.sms.create');
    Route::post('/ai_credits/{aiCreditOrder}/pay_online', 'credit')->whereUuid('aiCreditOrder')->name('ai_credits.online')->middleware('permission:'.AiCreditKeys::BUY);
});
