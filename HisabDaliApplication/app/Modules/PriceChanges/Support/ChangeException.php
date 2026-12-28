<?php

namespace App\Modules\PriceChanges\Support;

use RuntimeException;

/** Something the pages of price changes refuse; the words are lang price_changes.errors.<reason>. Added by hand (batch 39). */
final class ChangeException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('price_changes.errors.'.$this->reason, $this->values);
    }
}
