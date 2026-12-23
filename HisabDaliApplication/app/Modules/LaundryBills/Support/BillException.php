<?php

namespace App\Modules\LaundryBills\Support;

use RuntimeException;

/** M43.05 A refusal of a laundry bill, said in the user's language. Added by hand (batch 27). */
final class BillException extends RuntimeException
{
    /** @param array<string, string|int> $replace */
    public function __construct(public readonly string $reason, public readonly array $replace = [], public readonly string $field = 'payments')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('laundry_bills.errors.'.$this->reason, $this->replace);
    }
}
