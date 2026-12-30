<?php

namespace App\Modules\ServicePlans\Support;

use RuntimeException;

/** Something packages and contracts refuse; the words are lang service_contracts.errors.<reason>. Added by hand (batch 48). */
final class ContractException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'contract')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('service_contracts.errors.'.$this->reason, $this->values);
    }
}
