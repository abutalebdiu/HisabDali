<?php

namespace App\Modules\GarageWarranties\Support;

use RuntimeException;

/** M84.05 A refusal, said in the user's language (lang garage_warranties.errors.<reason>). Added by hand (batch 47). */
final class WarrantyException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly string $field = 'form', public readonly array $values = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('garage_warranties.errors.'.$this->reason, $this->values);
    }
}
