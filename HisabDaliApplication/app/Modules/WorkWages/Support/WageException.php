<?php

namespace App\Modules\WorkWages\Support;

use RuntimeException;

/** Something the wages of a trade refuse; the words are lang work_wages.errors.<reason>. Added by hand (batch 42). */
final class WageException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('work_wages.errors.'.$this->reason, $this->values);
    }
}
