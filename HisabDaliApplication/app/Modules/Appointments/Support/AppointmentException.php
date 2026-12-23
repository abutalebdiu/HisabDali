<?php

namespace App\Modules\Appointments\Support;

use RuntimeException;

/** Something the appointment pages refuse; the words are lang appointments.errors.<reason>. Added by hand (batch 26). */
final class AppointmentException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'visit')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('appointments.errors.'.$this->reason, $this->values);
    }
}
