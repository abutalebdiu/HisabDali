<?php

namespace App\Modules\ServiceBills\Support;

use RuntimeException;

/** Something the bill of a service refuses; the words are lang service_bill.errors.<reason>. Added by hand (batch 23). */
final class BillException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'amount')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('service_bill.errors.'.$this->reason, $this->values);
    }
}
