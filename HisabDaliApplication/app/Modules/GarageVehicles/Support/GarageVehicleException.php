<?php

namespace App\Modules\GarageVehicles\Support;

use App\Modules\GarageVehicles\Models\GarageVehicle;
use RuntimeException;

/** Something the pages of the customers' vehicles refuse, said in the user's language: lang garage_vehicles.errors.<reason>. $there = the vehicle that has the number already. Added by hand (batch 47). */
final class GarageVehicleException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly ?GarageVehicle $there = null)
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('garage_vehicles.errors.'.$this->reason, $this->values);
    }
}
