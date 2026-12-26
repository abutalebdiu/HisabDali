<?php

namespace App\Modules\SackAdvances\Support;

use RuntimeException;

/** Something the advances against sacks refuse; the words are lang <file>.errors.<reason>. Added by hand (batch 37). */
final class AdvanceException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', private readonly string $words = 'sack_advances')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
