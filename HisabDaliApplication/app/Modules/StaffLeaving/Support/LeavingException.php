<?php

namespace App\Modules\StaffLeaving\Support;

use RuntimeException;

/** Something a final settlement or a certificate refuses; the words are lang staff_leaving.errors.<reason>. Added by hand (batch 26). */
final class LeavingException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'leaving')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('staff_leaving.errors.'.$this->reason, $this->values);
    }
}
