<?php

namespace App\Modules\MillCosts\Support;

use RuntimeException;

/** Something the page of costs refuses; the words are lang mill_costs.errors.<reason>. Added by hand (batch 37). */
final class MillCostException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('mill_costs.errors.'.$this->reason);
    }
}
