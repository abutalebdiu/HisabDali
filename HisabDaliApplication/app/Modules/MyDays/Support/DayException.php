<?php

namespace App\Modules\MyDays\Support;

use RuntimeException;

/** Something the pages of the special days refuse; the words are lang my_days.errors.<reason>. Added by hand (batch 34). */
final class DayException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('my_days.errors.'.$this->reason, $this->values);
    }
}
