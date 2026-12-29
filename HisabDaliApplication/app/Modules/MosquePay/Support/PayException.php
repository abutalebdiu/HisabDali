<?php

namespace App\Modules\MosquePay\Support;

use RuntimeException;

/** Something the pay of a mosque refuses; the words are lang mosque_pay.errors.<reason>. Added by hand (batch 30). */
final class PayException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) PayHouses::say('errors.'.$this->reason, $this->values);
    }
}
