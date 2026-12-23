<?php

namespace App\Modules\SalonSupplies\Support;

use RuntimeException;

/** Something the pages of cosmetics refuse; the words are lang salon_supplies.errors.<reason>. Added by hand (batch 26). */
final class SupplyException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('salon_supplies.errors.'.$this->reason, $this->values);
    }
}
