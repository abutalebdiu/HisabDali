<?php

namespace App\Modules\OnlinePayments\Support;

use RuntimeException;

/** M18.03, M18.04 Why a payment, a release or a refund cannot go on; words in lang online_payment.errors.*. Added by hand (batch 15). */
final class OnlinePaymentException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'payment')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return trim((string) __('online_payment.errors.'.$this->reason, $this->values));
    }
}
