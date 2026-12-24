<?php

namespace App\Modules\Meetings\Support;

use RuntimeException;

/** Something a meeting or a decision refuses; the words are lang meetings.errors.<reason>. Added by hand (batch 31). */
final class MeetingException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('meetings.errors.'.$this->reason, $this->values);
    }
}
