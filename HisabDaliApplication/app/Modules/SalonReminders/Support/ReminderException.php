<?php

namespace App\Modules\SalonReminders\Support;

use RuntimeException;

/** Something the reminders refuse; the words are lang salon_reminders.errors.<reason>. Added by hand (batch 26). */
final class ReminderException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'rule')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('salon_reminders.errors.'.$this->reason, $this->values);
    }
}
