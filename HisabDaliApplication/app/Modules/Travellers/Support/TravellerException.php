<?php

namespace App\Modules\Travellers\Support;

use RuntimeException;

/** Something the pages of travellers refuse; the words are lang travellers.errors.<reason>. Added by hand (batch 27). */
final class TravellerException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'traveller')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('travellers.errors.'.$this->reason, $this->values);
    }
}
