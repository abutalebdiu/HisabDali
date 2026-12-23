<?php

namespace App\Modules\MarketPrices\Support;

/**
 * M29.01 What a thing costs in an area as it was told last: one line of the
 * price board. Sums are "milli" (see PriceUnits: money(), toPaisa(), range()).
 * Added by hand (batch 25).
 */
final readonly class PriceNow
{
    public function __construct(
        public string $subjectId,
        /** farm, wholesale or retail (words: market_prices.kinds.*). */
        public string $kind,
        /** How near the markets are: upazila, district, division or country (words: market_prices.areas.*). */
        public string $area,
        /** The newest day a price was told, Y-m-d, and how many days ago that is. */
        public string $day,
        public int $ageDays,
        /** The oldest day among the markets counted (each market counts with its own newest day, at most a few days apart). */
        public string $fromDay,
        public int $low,
        public int $high,
        /** The middle of the markets' middles. */
        public int $middle,
        /** How many markets, and out of how many told prices. */
        public int $markets,
        public int $reports,
        /** True when every market counted has a checked price; false = at least one is only told by people. */
        public bool $checked,
        /** @var list<string> ids of the markets counted */
        public array $marketIds,
    ) {}
}
