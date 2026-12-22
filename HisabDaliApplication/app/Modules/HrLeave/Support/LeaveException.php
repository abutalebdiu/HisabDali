<?php

namespace App\Modules\HrLeave\Support;

use RuntimeException;

/** Something leave refuses; the words are lang hr_leave.errors.<reason>. Added by hand (batch 19). */
final class LeaveException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'leave')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('hr_leave.errors.'.$this->reason, $this->values);
    }
}
