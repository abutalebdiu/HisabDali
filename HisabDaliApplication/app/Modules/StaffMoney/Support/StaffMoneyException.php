<?php

namespace App\Modules\StaffMoney\Support;

use RuntimeException;

/** Something the money of employees refuses; the words are lang staff_money.errors.<reason>. Added by hand (batch 19). */
final class StaffMoneyException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'money')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('staff_money.errors.'.$this->reason, $this->values);
    }
}
