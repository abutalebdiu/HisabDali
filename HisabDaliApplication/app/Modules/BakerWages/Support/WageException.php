<?php

namespace App\Modules\BakerWages\Support;

use RuntimeException;

/** Something the wages of makers refuse; the words are lang baker_wages.errors.<reason>. Added by hand (batch 40). */
final class WageException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('baker_wages.errors.'.$this->reason, $this->values);
    }
}
