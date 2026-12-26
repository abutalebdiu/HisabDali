<?php

namespace App\Modules\Warranties\Support;

use RuntimeException;

/** Something the pages of warranties and their work refuse; the words are lang warranty_claims.errors.<reason>. Added by hand (batch 38). */
final class WarrantyException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('warranty_claims.errors.'.$this->reason, $this->values);
    }
}
