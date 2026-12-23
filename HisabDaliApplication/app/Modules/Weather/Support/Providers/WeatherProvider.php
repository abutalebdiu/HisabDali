<?php

namespace App\Modules\Weather\Support\Providers;

use App\Modules\Weather\Support\DayForecast;
use App\Modules\Weather\Support\WeatherException;

/**
 * M28.01 A service that tells the weather. It gets a point on the map and
 * nothing else: no name of a farm, no person, no exact place of a field.
 * The words of a day (clear, rain, storm ...) are ours; dangers are found by
 * WeatherRules, not here. A new service: a class of this interface, a line
 * in Services::CLASSES and its words in lang weather_admin.services.
 * Added by hand (batch 25).
 */
interface WeatherProvider
{
    public static function key(): string;

    /** Whether it needs a key of its own before it can be asked. */
    public static function needsKey(): bool;

    /**
     * Today and the days after it, in Bangladesh.
     *
     * @return list<DayForecast>
     *
     * @throws WeatherException
     */
    public function forecast(float $lat, float $lng, int $days): array;

    /** Warnings of the government that came with the last answer. @return list<array{event: string, sender: string, until: ?string}> */
    public function alerts(): array;
}
