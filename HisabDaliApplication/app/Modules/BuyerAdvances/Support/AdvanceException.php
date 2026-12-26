<?php

namespace App\Modules\BuyerAdvances\Support;

use RuntimeException;

/** Something a booking refuses; the words are lang buyer_advances.errors.<reason>. Added by hand (batch 36). */
final class AdvanceException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('buyer_advances.errors.'.$this->reason, $this->values);
    }
}
