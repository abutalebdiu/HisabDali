<?php

namespace App\Modules\DriverLedger\Support;

use RuntimeException;

/** Something the driver's book refuses; the words are lang driver_ledger.errors.<reason>. Added by hand (batch 24). */
final class DriverLedgerException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'view')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('driver_ledger.errors.'.$this->reason, $this->values);
    }
}
