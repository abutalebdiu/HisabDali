<?php

namespace App\Modules\PoultryEggs\Support;

use RuntimeException;

/** Something the pages of eggs, sales and profit of a poultry farm refuse; the words are lang <reason>, for example poultry_eggs.errors.changed. Added by hand (batch 35). */
final class PoultryException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->reason, $this->values);
    }
}
