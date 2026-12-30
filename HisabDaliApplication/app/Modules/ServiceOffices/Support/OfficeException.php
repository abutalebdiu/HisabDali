<?php

namespace App\Modules\ServiceOffices\Support;

use RuntimeException;

/** M81.16 Something an account of an office refuses; the words are lang service_offices.errors.<reason>. Added by hand (batch 48). */
final class OfficeException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'office')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('service_offices.errors.'.$this->reason, $this->values);
    }
}
