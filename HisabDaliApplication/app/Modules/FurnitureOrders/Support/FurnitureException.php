<?php

namespace App\Modules\FurnitureOrders\Support;

use RuntimeException;

/** Something the pages of orders for furniture refuse; the words are lang furniture_orders.errors.<reason>. Added by hand (batch 42). */
final class FurnitureException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('furniture_orders.errors.'.$this->reason, $this->values);
    }
}
