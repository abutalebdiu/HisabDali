<?php

namespace App\Modules\MarketPrices\Support;

use App\Modules\MarketPrices\Models\PriceMarket;

/** M29.01 The newest price of a thing at one market. Sums are "milli" (see PriceUnits). Added by hand (batch 25). */
final readonly class MarketNow
{
    public function __construct(
        public PriceMarket $market,
        public string $kind,
        /** Y-m-d, and how many days ago. */
        public string $day,
        public int $ageDays,
        public int $low,
        public int $high,
        public int $middle,
        /** Told prices behind it. */
        public int $reports,
        /** False = told by people, not checked yet. */
        public bool $checked,
        /** upazila, district, division or country, seen from the place asked for. */
        public string $near,
    ) {}
}
