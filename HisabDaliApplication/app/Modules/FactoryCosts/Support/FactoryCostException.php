<?php

namespace App\Modules\FactoryCosts\Support;

use RuntimeException;

/** Something the pages of costs of a factory refuse; the words are lang factory_costs.errors.<reason>. Added by hand (batch 42). */
final class FactoryCostException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('factory_costs.errors.'.$this->reason);
    }
}
