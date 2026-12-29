<?php

namespace App\Modules\BakeSupplies\Support;

use RuntimeException;

/** Something the round refuses; the words are lang bake_supplies.errors.<reason>. Added by hand (batch 40). */
final class SupplyException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('bake_supplies.errors.'.$this->reason, $this->values);
    }
}
