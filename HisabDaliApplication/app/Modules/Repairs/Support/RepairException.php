<?php

namespace App\Modules\Repairs\Support;

use RuntimeException;

/** Something the pages of a repair refuse, said in the user's language: lang repairs.errors.<reason>. Added by hand (batch 38). */
final class RepairException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('repairs.errors.'.$this->reason, $this->values);
    }
}
