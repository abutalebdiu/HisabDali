<?php

namespace App\Modules\Weather\Support;

use Carbon\CarbonImmutable;

/**
 * M28.01 The forecast of a place as it is kept here: today and the days
 * after it, in order. "stale" is true when it is older than it should be
 * (the service did not answer); it is still the last one that was told.
 * Added by hand (batch 25).
 */
final readonly class PlaceForecast
{
    /** @param list<DayForecast> $days */
    public function __construct(
        public string $place,
        public CarbonImmutable $fetched_at,
        public bool $stale,
        public array $days,
        public ?string $place_id = null,
        // The key of the service it came from; "fake" is made up.
        public ?string $provider = null,
        /** @var list<string> warnings of the government as the service passed them on, in English */
        public array $alerts = [],
    ) {}

    public function day(string $date): ?DayForecast
    {
        foreach ($this->days as $day) {
            if ($day->date === $date) {
                return $day;
            }
        }

        return null;
    }

    /** Made up, for trying the pages; never to be used for work in the field. */
    public function isSample(): bool
    {
        return $this->provider === 'fake';
    }
}
