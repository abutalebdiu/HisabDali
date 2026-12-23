<?php

namespace App\Modules\SalonServices\Support;

use RuntimeException;

/** Something the pages of services and staff of a salon refuse; the words are lang salon_services.errors.<reason>. Added by hand (batch 26). */
final class SalonException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'salon')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('salon_services.errors.'.$this->reason, $this->values);
    }
}
