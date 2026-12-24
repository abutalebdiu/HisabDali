<?php

namespace App\Modules\HomeSavings\Support;

use RuntimeException;

/** Something the savings or the lending of a home refuse; the words are lang <file>.errors.<reason>. Added by hand (batch 32). */
final class HomeException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'home_savings')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
