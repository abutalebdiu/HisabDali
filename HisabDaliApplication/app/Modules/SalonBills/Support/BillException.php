<?php

namespace App\Modules\SalonBills\Support;

use RuntimeException;

/** Something the bill of a salon refuses; the words are lang salon_bills.errors.<reason>. Added by hand (batch 26). */
final class BillException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'services')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('salon_bills.errors.'.$this->reason, $this->values);
    }
}
