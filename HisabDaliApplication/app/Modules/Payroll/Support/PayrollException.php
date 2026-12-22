<?php

namespace App\Modules\Payroll\Support;

use RuntimeException;

/** Something payroll refuses; the words are lang payroll.errors.<reason>. Added by hand (batch 19). */
final class PayrollException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'run')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('payroll.errors.'.$this->reason, $this->values);
    }
}
