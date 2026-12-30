<?php

namespace App\Modules\GarageMechanics\Support;

use RuntimeException;

/** M84.04 Something about a mechanic, his work or his commission that is not possible; the words are lang garage_commission.errors.<reason>. Added by hand (batch 47). */
final class MechanicException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('garage_commission.errors.'.$this->reason, $this->values);
    }
}
