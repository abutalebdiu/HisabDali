<?php

namespace App\Modules\ConBills\Support;

use RuntimeException;

/** Something running bills, the client's money or securities refuse; the words are lang con_bills.errors.<reason>. Added by hand (batch 28). */
final class BillException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('con_bills.errors.'.$this->reason, $this->values);
    }
}
