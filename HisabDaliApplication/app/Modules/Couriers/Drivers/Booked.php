<?php

namespace App\Modules\Couriers\Drivers;

/** M19.04 The courier's answer to a booking. Added by hand (batch 17). */
final readonly class Booked
{
    public function __construct(public string $consignment, public ?string $tracking = null, public ?int $chargePaisa = null, public ?string $theirs = null) {}
}
