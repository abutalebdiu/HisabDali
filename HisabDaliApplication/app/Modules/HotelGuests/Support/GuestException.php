<?php

namespace App\Modules\HotelGuests\Support;

use RuntimeException;

/** Something the desk, the guest book or the papers refuse, said in the user's language: words are lang <file>.errors.<reason>. Added by hand (batch 41). */
final class GuestException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'hotel_guests')
    {
        parent::__construct($words.'.'.$reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
