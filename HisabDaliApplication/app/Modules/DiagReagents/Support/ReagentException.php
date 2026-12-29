<?php

namespace App\Modules\DiagReagents\Support;

use RuntimeException;

/** Something the reagents of a centre refuse; the words are lang diag_reagents.errors.<reason>. Added by hand (batch 45). */
final class ReagentException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('diag_reagents.errors.'.$this->reason, $this->values);
    }
}
