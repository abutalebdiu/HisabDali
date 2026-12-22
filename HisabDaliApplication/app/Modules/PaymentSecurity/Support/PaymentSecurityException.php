<?php

namespace App\Modules\PaymentSecurity\Support;

use RuntimeException;

/** M26.09 Why a point cannot be signed or taken back; words in lang payment_security.errors.*. Added by hand (batch 16). */
final class PaymentSecurityException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('payment_security.errors.'.$this->reason);
    }
}
