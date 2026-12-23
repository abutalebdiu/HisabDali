<?php

namespace App\Modules\StaffFunds\Support;

use RuntimeException;

/** Something the funds of employees refuse; the words are lang staff_funds.errors.<reason>. Added by hand (batch 26). */
final class StaffFundException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'fund')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('staff_funds.errors.'.$this->reason, $this->values);
    }
}
