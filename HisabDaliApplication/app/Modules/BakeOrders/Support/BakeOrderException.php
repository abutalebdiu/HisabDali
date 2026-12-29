<?php

namespace App\Modules\BakeOrders\Support;

use RuntimeException;

/** Something an order for an event refuses; the words are lang bake_orders.errors.<reason>. Added by hand (batch 40). */
final class BakeOrderException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('bake_orders.errors.'.$this->reason, $this->values);
    }
}
