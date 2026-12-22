<?php

namespace App\Modules\OnlinePayments\Purposes;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;

/**
 * What an online payment is for (online_payments.purpose): an order, or
 * something of HisabDali's own (a fee invoice, SMS, AI credit; M32.05).
 * OnlinePayments asks the gateway and calls this once the money is there.
 * Added by hand (batch 16).
 */
interface Purpose
{
    /** Locks what is paid for, before the payment's own row. Inside a transaction. */
    public function lock(OnlinePayment $payment): void;

    /**
     * The money is at the gateway, the payment is marked as paid; inside the
     * same transaction. What has no use any more (called off, paid twice)
     * must go back: Refunds::owe().
     *
     * @return int paisa that go back
     */
    public function received(OnlinePayment $payment): int;

    /** The number of what is paid for: "HD-261222-0001", "INV-26-000012". */
    public function about(OnlinePayment $payment): string;

    /** Where the payer's browser goes when it comes back from the gateway. */
    public function backUrl(OnlinePayment $payment): string;

    /** Where an admin sees what was paid, or null. */
    public function adminUrl(OnlinePayment $payment): ?string;

    /** A mobile number for the card company's form, "01…"; empty when there is none. */
    public function mobile(OnlinePayment $payment): string;

    /** Tell the payer that money goes back to them ("refund_due") or went ("refunded"). Never throws. */
    public function tellRefund(PaymentRefund $refund, string $what): void;
}
