<?php

namespace App\Modules\LaundryOrders\Support;

use RuntimeException;

/** Something an order of a laundry refuses; the words are lang laundry_orders.errors.<reason>. Added by hand (batch 27). */
final class OrderException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'order')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('laundry_orders.errors.'.$this->reason, $this->values);
    }
}
