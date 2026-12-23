<?php

namespace App\Modules\SalonPackages\Support;

use RuntimeException;

/** Something packages and cards refuse; the words are lang salon_packages.errors.<reason>. Added by hand (batch 26). */
final class PlanException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'plan')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('salon_packages.errors.'.$this->reason, $this->values);
    }
}
