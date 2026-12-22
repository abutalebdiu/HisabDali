<?php

namespace App\Modules\Complaints\Support;

use RuntimeException;

/** Something Complaints refuses; the words are lang complaint.errors.<reason>. Added by hand (batch 15). */
final class ComplaintException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'body')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('complaint.errors.'.$this->reason, $this->values);
    }
}
