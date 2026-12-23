<?php

namespace App\Modules\VehicleIncidents\Support;

use RuntimeException;

/** Something the pages of accidents and fines refuse; the words are lang vehicle_incidents.errors.<reason>. Added by hand (batch 24). */
final class IncidentException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'incident')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('vehicle_incidents.errors.'.$this->reason, $this->values);
    }
}
