<?php

namespace App\Modules\ChargingGarage\Support;

use RuntimeException;

/** Something the charging garage refuses; the words are lang charging.errors.<reason>. Added by hand (batch 26). */
final class ChargingException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'rows')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('charging.errors.'.$this->reason, $this->values);
    }
}
