<?php

namespace App\Modules\Weather\Support;

use App\Models\District;
use App\Models\Upazila;

/**
 * M28.01 Where the forecast is asked for: the point of the upazila, or of
 * its district when no point of the upazila is known (/admin/locations).
 * All farms of an upazila are one spot. Only this point goes to the
 * service, never where a field or a house lies. Added by hand (batch 25).
 */
final readonly class Spot
{
    public function __construct(
        public string $key,
        public float $lat,
        public float $lng,
        public District $district,
        // Empty when the point is that of the district.
        public ?Upazila $upazila = null,
    ) {}

    /** "সাভার, ঢাকা" or "ঢাকা জেলা". */
    public function label(): string
    {
        return $this->upazila !== null
            ? $this->upazila->label().', '.$this->district->label()
            : (string) __('weather.district_place', ['name' => $this->district->label()]);
    }

    public function ofDistrict(): bool
    {
        return $this->upazila === null;
    }
}
