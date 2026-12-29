<?php

namespace App\Modules\VetAnimals\Support;

use RuntimeException;

/** Something the pages of a vet clinic refuse; the words are lang <words>.errors.<reason>. Added by hand (batch 45). */
final class VetException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'vet_animals')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
