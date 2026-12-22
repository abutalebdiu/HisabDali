<?php

namespace App\Modules\OnlinePayments\Gateways;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;

/**
 * M18.06 A payment company whose server sends money back to the payer when
 * asked. One without it (Nagad gives no way for it that is public) is paid
 * back by hand on the company's own page. Added by hand (batch 16).
 */
interface PaysBack
{
    /**
     * Ask for it, once: a second call could pay twice.
     *
     * @throws OnlinePaymentException gateway_down when nobody answered: it may have gone or not
     */
    public function payBack(OnlinePayment $payment, PaymentRefund $refund): PaidBack;

    /** How one that was asked for stands; moves nothing. @throws OnlinePaymentException gateway_down */
    public function askPaidBack(OnlinePayment $payment, PaymentRefund $refund): PaidBack;
}
