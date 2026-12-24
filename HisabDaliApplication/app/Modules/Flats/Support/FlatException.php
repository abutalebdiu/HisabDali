<?php

namespace App\Modules\Flats\Support;

use RuntimeException;

/** Something a building (M50) refuses; the words are lang <words>.errors.<reason>, shown at the field. Added by hand (batch 31). */
final class FlatException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'flats')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
