<?php

namespace App\Modules\SalonCommission\Support;

use RuntimeException;

/** Something the pages of commission refuse; the words are lang salon_commission.errors.<reason>. Added by hand (batch 26). */
final class CommissionException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('salon_commission.errors.'.$this->reason, $this->values);
    }
}
