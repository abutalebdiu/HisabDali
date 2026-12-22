<?php

namespace App\Modules\PlatformPay\Support;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M32.05 For the rows of payments to HisabDali (invoice_payments, payment_claims, ai_credit_payments): was it paid through a payment company, and through which. Added by hand (batch 16). */
trait PaidOnline
{
    public function onlinePayment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }

    public function isOnline(): bool
    {
        return $this->online_payment_id !== null;
    }

    /** "bKash", or "bKash (paid online)". */
    public function methodText(): string
    {
        $way = (string) __('invoice_payments.options.method.'.$this->method);

        return $this->isOnline() ? (string) __('platform_pay.online_way', ['way' => $way]) : $way;
    }
}
