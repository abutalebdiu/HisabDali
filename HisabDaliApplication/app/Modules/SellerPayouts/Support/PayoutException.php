<?php

namespace App\Modules\SellerPayouts\Support;

use RuntimeException;

/** M18.11 Why a payout or an account cannot go on; words in lang seller_payout.errors.*. Added by hand (batch 16). */
final class PayoutException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'payout')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('seller_payout.errors.'.$this->reason, $this->values);
    }
}
