<?php

namespace App\Modules\FactoryBuyers\Support;

use RuntimeException;

/** Something the orders of buyers refuse; the words are lang factory_buyers.errors.<reason>. Added by hand (batch 42). */
final class BuyerException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('factory_buyers.errors.'.$this->reason, $this->values);
    }
}
