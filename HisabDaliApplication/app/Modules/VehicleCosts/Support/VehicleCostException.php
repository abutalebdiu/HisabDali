<?php

namespace App\Modules\VehicleCosts\Support;

use RuntimeException;

/** Something the repairs of vehicles refuse; the words are lang vehicle_costs.errors.<reason>. Added by hand (batch 24). */
final class VehicleCostException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'title')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('vehicle_costs.errors.'.$this->reason, $this->values);
    }
}
