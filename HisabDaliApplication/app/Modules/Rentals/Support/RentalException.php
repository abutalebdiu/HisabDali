<?php

namespace App\Modules\Rentals\Support;

use RuntimeException;

/** Something the rental pages refuse; the words are lang rentals.errors.<reason>. Added by hand (batch 24). */
final class RentalException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'rental')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('rentals.errors.'.$this->reason, $this->values);
    }
}
