<?php

namespace App\Modules\TravelReminders\Support;

use RuntimeException;

/** M44.06 A refusal, said in the user's language (lang travel_reminders.errors.<reason>). Added by hand (batch 28). */
final class ReminderException extends RuntimeException
{
    /** @param array<string, string|int> $replace */
    public function __construct(public readonly string $reason, public readonly array $replace = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('travel_reminders.errors.'.$this->reason, $this->replace);
    }
}
