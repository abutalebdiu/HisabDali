<?php

namespace App\Modules\EventBookings\Support;

use RuntimeException;

/** Something the pages of a booking refuse, said in the user's language: $key is "file.reason" and the words are lang <file>.errors.<reason>. Shared by EventBookings and EventMoney. Added by hand (batch 40). */
final class EventException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $key, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($key);
    }

    public function reason(): string
    {
        return substr($this->key, strpos($this->key, '.') + 1);
    }

    public function userMessage(): string
    {
        return (string) __(preg_replace('/\./', '.errors.', $this->key, 1), $this->values);
    }
}
