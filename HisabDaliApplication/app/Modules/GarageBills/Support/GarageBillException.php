<?php

namespace App\Modules\GarageBills\Support;

use RuntimeException;

/** Something the pages of bills and outside parts of a garage refuse, said in the user's language: lang garage_bills.errors.<reason>. Added by hand (batch 47). */
final class GarageBillException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('garage_bills.errors.'.$this->reason, $this->values);
    }
}
