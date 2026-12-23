<?php

namespace App\Modules\PriceBoard\Support;

use App\Models\Business;
use App\Models\District;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;

/** M29.02 The place whose prices are shown: that of the business, or a district somebody looks at. Without a district: the whole country. Added by hand (batch 25). */
final readonly class Place
{
    private function __construct(
        /** Key of the district ("dhaka"), null = the whole country. */
        public ?string $district,
        public ?string $upazila,
        public ?string $districtId,
        public ?string $upazilaId,
        public ?string $divisionId,
        /** The place of the open business itself. */
        public bool $own,
    ) {}

    public static function of(Business $business): self
    {
        $ids = PriceBook::placeOf($business);

        return new self($ids['district_id'] === null ? null : $business->district, $ids['upazila_id'] === null ? null : $business->upazila, $ids['district_id'], $ids['upazila_id'], $ids['division_id'], true);
    }

    /** A district by its key; one that is not there is the whole country. */
    public static function district(?string $key): self
    {
        $row = Locations::district($key) === null ? null : District::byKey($key)?->current();

        return new self($row === null ? null : $key, null, $row?->getKey(), null, $row?->division_id, false);
    }

    /** "সাভার, ঢাকা", "ঢাকা" or "সারা দেশ". */
    public function label(): string
    {
        return match (true) {
            $this->district === null => (string) __('price_board.whole_country'),
            $this->upazila !== null => Upazilas::label($this->district, $this->upazila).', '.self::name($this->district),
            default => self::name($this->district),
        };
    }

    /** The id behind an area of PriceBook (upazila, district, division; country = null). */
    public function idOf(string $area): ?string
    {
        return match ($area) {
            'upazila' => $this->upazilaId,
            'district' => $this->districtId,
            'division' => $this->divisionId,
            default => null,
        };
    }

    /** What an area is called seen from here: "সাভার উপজেলা", "ঢাকা জেলা", "ঢাকা বিভাগ", "সারা দেশ". */
    public function areaName(string $area): string
    {
        $name = match ($area) {
            'upazila' => $this->upazila === null ? null : Upazilas::label($this->district, $this->upazila),
            'district' => $this->district === null ? null : self::name($this->district),
            'division' => $this->district === null ? null : Locations::divisions()[Locations::district($this->district)['division']][app()->getLocale() === 'en' ? 'en' : 'bn'],
            default => null,
        };

        return match (true) {
            $name === null => (string) __('price_board.whole_country'),
            // A city corporation is no upazila.
            $area === 'upazila' && preg_match('/কর্পোরেশন|corporation/iu', $name) === 1 => $name,
            default => (string) __('price_board.areas.'.$area, ['name' => $name]),
        };
    }

    private static function name(string $district): string
    {
        return Locations::district($district)[app()->getLocale() === 'en' ? 'en' : 'bn'];
    }
}
