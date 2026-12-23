<?php

namespace App\Modules\ServiceBookings\Support;

use RuntimeException;

/** Something a booking of a service refuses; the words are lang service_booking.errors.<reason>. Added by hand (batch 22). */
final class BookingException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'booking')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('service_booking.errors.'.$this->reason, $this->values);
    }
}
