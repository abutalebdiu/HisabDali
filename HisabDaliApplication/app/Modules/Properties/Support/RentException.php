<?php

namespace App\Modules\Properties\Support;

use RuntimeException;

/** Something the pages of a landlord (M55) refuse; the words are lang <words>.errors.<reason>, shown at the field. Added by hand (batch 33). */
final class RentException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'rent_units')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
