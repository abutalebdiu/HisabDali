<?php

namespace App\Modules\RentalHandovers\Support;

use RuntimeException;

/** Something handing over or taking back refuses; the words are lang rental_handovers.errors.<reason>. Added by hand (batch 24). */
final class HandoverException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'handover')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('rental_handovers.errors.'.$this->reason, $this->values);
    }
}
