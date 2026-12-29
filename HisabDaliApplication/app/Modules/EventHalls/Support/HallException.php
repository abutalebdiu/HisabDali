<?php

namespace App\Modules\EventHalls\Support;

use RuntimeException;

/** Something the pages of halls and shifts refuse; the words are lang event_halls.errors.<reason>. Added by hand (batch 40). */
final class HallException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('event_halls.errors.'.$this->reason, $this->values);
    }
}
