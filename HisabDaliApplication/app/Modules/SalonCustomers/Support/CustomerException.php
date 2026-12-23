<?php

namespace App\Modules\SalonCustomers\Support;

use RuntimeException;

/** Something the customer page refuses; the words are lang salon_customers.errors.<reason>. Added by hand (batch 26). */
final class CustomerException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'customer')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('salon_customers.errors.'.$this->reason, $this->values);
    }
}
