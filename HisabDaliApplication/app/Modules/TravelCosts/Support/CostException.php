<?php

namespace App\Modules\TravelCosts\Support;

use RuntimeException;

/** Something the costs of a group refuse; the words are lang travel_costs.errors.<reason>. Added by hand (batch 28). */
final class CostException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'cost')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('travel_costs.errors.'.$this->reason, $this->values);
    }
}
