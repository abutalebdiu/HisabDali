<?php

namespace App\Modules\TailorWages\Support;

use RuntimeException;

/** Something the wages of tailors refuse; the words are lang tailor_wages.errors.<reason>. Added by hand (batch 38). */
final class WageException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('tailor_wages.errors.'.$this->reason, $this->values);
    }
}
