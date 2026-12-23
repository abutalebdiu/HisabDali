<?php

namespace App\Modules\Trips\Support;

use RuntimeException;

/** Something the trip pages refuse; the words are lang trips.errors.<reason>. Added by hand (batch 24). */
final class TripException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'trip')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('trips.errors.'.$this->reason, $this->values);
    }
}
