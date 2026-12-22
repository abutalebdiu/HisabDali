<?php

namespace App\Modules\Drivers\Support;

use RuntimeException;

/** Something the driver or duty pages refuse; the words are lang drivers.errors.<reason> or vehicle_duties.errors.<reason>. Added by hand (batch 21). */
final class DriverException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'driver', public readonly string $words = 'drivers')
    {
        parent::__construct($reason);
    }

    public static function duty(string $reason, array $values = [], string $field = 'asset_id'): self
    {
        return new self($reason, $values, $field, 'vehicle_duties');
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
