<?php

namespace App\Modules\Weather\Support;

use App\Modules\Weather\Support\DayForecast as Day;

/** M28.01 The dangers of a day by the limits of the admin: storm, heavy rain, cold, heat, fog. Found when it is read, so that a new limit counts at once. Added by hand (batch 25). */
final class WeatherRules
{
    public static function read(Day $d): Day
    {
        $x = fn (string $key) => (float) WeatherSettings::get($key);
        // Where the chance is told and small, a big sum or a thunder sign alone is no warning.
        $chance = $d->rain_chance ?? 100;
        $heavy = $chance >= $x('rain_care') && (($d->rain_mm ?? 0) >= $x('heavy_mm') || ($d->rain_mm === null && $d->code === Day::HEAVY_RAIN));
        $windy = ($d->wind_kmh ?? 0) >= $x('storm_wind');

        return $d->with(
            match (true) {
                $windy => Day::STORM, $heavy && $d->code !== Day::STORM => Day::HEAVY_RAIN,
                // The service called a day heavy that is not by our limit.
                $d->code === Day::HEAVY_RAIN && ! $heavy => Day::RAIN,
                default => $d->code,
            },
            match (true) {
                $windy, $d->code === Day::STORM && $chance >= $x('rain_no') => 'storm',
                $heavy => 'heavy_rain',
                $d->min !== null && $d->min <= $x('cold') => 'cold',
                $d->max !== null && $d->max >= $x('heat') => 'heat',
                $d->code === Day::FOG => 'fog',
                default => null,
            },
        );
    }
}
