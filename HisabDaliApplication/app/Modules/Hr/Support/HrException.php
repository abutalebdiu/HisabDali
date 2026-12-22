<?php

namespace App\Modules\Hr\Support;

use RuntimeException;

/** Something HR refuses; the words are lang hr.errors.<reason>. Added by hand (batch 18). */
final class HrException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'employee')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('hr.errors.'.$this->reason, $this->values);
    }
}
