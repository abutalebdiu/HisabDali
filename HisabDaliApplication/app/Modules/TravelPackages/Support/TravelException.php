<?php

namespace App\Modules\TravelPackages\Support;

use RuntimeException;

/** Something packages and groups of a travel agency refuse; the words are lang travel_packages.errors.<reason>. Added by hand (batch 27). */
final class TravelException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'travel')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('travel_packages.errors.'.$this->reason, $this->values);
    }
}
