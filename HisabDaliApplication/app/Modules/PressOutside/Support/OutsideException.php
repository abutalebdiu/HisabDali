<?php

namespace App\Modules\PressOutside\Support;

use RuntimeException;

/** Something the pages of work done outside refuse; the words are lang press_outside.errors.<reason>. Added by hand (batch 29). */
final class OutsideException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('press_outside.errors.'.$this->reason, $this->values);
    }
}
