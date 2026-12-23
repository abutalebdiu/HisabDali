<?php

namespace App\Modules\TravelBookings\Support;

use RuntimeException;

/** Something bookings of a travel agency refuse; the words are lang travel_bookings.errors.<reason>. Added by hand (batch 27). */
final class BookingException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'booking')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('travel_bookings.errors.'.$this->reason, $this->values);
    }
}
