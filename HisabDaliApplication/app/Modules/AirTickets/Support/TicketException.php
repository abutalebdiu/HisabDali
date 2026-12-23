<?php

namespace App\Modules\AirTickets\Support;

use RuntimeException;

/** Something air tickets refuse; the words are lang air_tickets.errors.<reason>. Added by hand (batch 27). */
final class TicketException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'ticket')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('air_tickets.errors.'.$this->reason, $this->values);
    }
}
