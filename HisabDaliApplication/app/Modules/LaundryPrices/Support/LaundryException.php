<?php

namespace App\Modules\LaundryPrices\Support;

use RuntimeException;

/** Something the pages of garments and prices of a laundry refuse; the words are lang laundry_prices.errors.<reason>. Added by hand (batch 27). */
final class LaundryException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'laundry')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('laundry_prices.errors.'.$this->reason, $this->values);
    }
}
