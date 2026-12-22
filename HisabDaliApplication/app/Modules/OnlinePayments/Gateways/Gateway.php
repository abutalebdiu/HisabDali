<?php

namespace App\Modules\OnlinePayments\Gateways;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;

/**
 * M18.03 One payment company. What the buyer's browser brings back is never
 * believed: check() asks the company's own server. A driver keeps nothing
 * and decides nothing about the order. Added by hand (batch 15).
 */
interface Gateway
{
    /** The keys of the merchant account it needs. @return array<string, bool> field => is it a long text (a key file) */
    public static function fields(): array;

    /**
     * Tell the company about the payment.
     *
     * @return array{url: string, ref: ?string} where the buyer goes, and the company's own name for the payment
     *
     * @throws OnlinePaymentException gateway_down, gateway_refused
     */
    public function start(OnlinePayment $payment, string $backUrl, string $notifyUrl): array;

    /**
     * How the payment stands at the company; may be asked again and again.
     *
     * @param  array<string, string>  $back  what came with the buyer's browser or the company's notice, empty when we ask by ourselves
     *
     * @throws OnlinePaymentException gateway_down when nobody answers: nothing is known then
     */
    public function check(OnlinePayment $payment, array $back = []): Outcome;
}
