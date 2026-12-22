<?php

namespace App\Modules\Couriers\Drivers;

/** M19.04 What a courier's server says about a parcel: its own word, and our state for it (null = a word that moves nothing). Added by hand (batch 17). */
final readonly class Said
{
    public function __construct(public string $theirs, public ?string $state = null, public ?string $words = null, public bool $there = true) {}
}
