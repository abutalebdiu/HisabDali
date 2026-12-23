<?php

namespace App\Modules\LaundryWork\Support;

use RuntimeException;

/** Something the work pages of a laundry refuse; the words are lang laundry_work.errors.<reason>. Added by hand (batch 27). */
final class WorkException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'work')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('laundry_work.errors.'.$this->reason, $this->values);
    }
}
