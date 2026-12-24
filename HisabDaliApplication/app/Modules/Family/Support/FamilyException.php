<?php

namespace App\Modules\Family\Support;

use RuntimeException;

/** M53 Something the pages of a family refuse; the words are lang family.errors.<reason>. Added by hand (batch 32). */
final class FamilyException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly string $field = 'form', public readonly array $values = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('family.errors.'.$this->reason, $this->values);
    }
}
