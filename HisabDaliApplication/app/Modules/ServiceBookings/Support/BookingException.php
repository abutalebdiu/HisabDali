<?php

namespace App\Modules\ServiceBookings\Support;

use RuntimeException;

/** Something a booking of a service refuses; the words are lang service_booking.errors.<reason>, or the reason is the whole name of words in another lang file (with a dot). Added by hand (batch 22). */
final class BookingException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'booking')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __(str_contains($this->reason, '.') ? $this->reason : 'service_booking.errors.'.$this->reason, $this->values);
    }
}
