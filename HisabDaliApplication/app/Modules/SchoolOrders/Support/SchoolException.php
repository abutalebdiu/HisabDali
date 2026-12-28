<?php

namespace App\Modules\SchoolOrders\Support;

use RuntimeException;

/** Something the pages of schools refuse; the words are lang school_orders.errors.<reason>. Added by hand (batch 39). */
final class SchoolException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('school_orders.errors.'.$this->reason, $this->values);
    }
}
