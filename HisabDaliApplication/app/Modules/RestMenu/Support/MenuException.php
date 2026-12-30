<?php

namespace App\Modules\RestMenu\Support;

use RuntimeException;

/** Something the pages of the menu, the recipes or their use of the stock refuse; the words are lang <words>.errors.<reason>. Added by hand (batch 46). */
final class MenuException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'rest_menu')
    {
        parent::__construct($reason);
    }

    public function at(string $field): self
    {
        return new self($this->reason, $this->values, $field, $this->words);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
