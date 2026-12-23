<?php

namespace App\Modules\LaundryTrips\Support;

use RuntimeException;

/** Something the pages of fetching and bringing refuse; the words are lang laundry_trips.errors.<reason>. Added by hand (batch 27). */
final class TripException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'trip')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('laundry_trips.errors.'.$this->reason, $this->values);
    }
}
