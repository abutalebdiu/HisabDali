<?php

namespace App\Modules\FuelLogs\Support;

use RuntimeException;

/** Something the fuel book refuses; the words are lang fuel_logs.errors.<reason>. Added by hand (batch 25). */
final class FuelException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'qty')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('fuel_logs.errors.'.$this->reason, $this->values);
    }
}
