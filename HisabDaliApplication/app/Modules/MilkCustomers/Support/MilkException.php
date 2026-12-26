<?php

namespace App\Modules\MilkCustomers\Support;

use RuntimeException;

/** Something the pages of milk customers, rounds and bills refuse; the words are lang milk_customers.errors.<reason>. Added by hand (batch 36). */
final class MilkException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('milk_customers.errors.'.$this->reason, $this->values);
    }
}
