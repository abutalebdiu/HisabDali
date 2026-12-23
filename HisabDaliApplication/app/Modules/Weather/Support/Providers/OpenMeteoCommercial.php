<?php

namespace App\Modules\Weather\Support\Providers;

use App\Modules\Weather\Support\DayForecast;
use App\Modules\Weather\Support\WeatherException;

/**
 * M28.01 Open-Meteo for customers (customer-api.open-meteo.com, paid, with a
 * key). Its free address is for non-commercial use only, so it is not used
 * here, not even for a try. The data are under CC BY 4.0: the pages name the
 * source (weather::partials.source). Added by hand (batch 25).
 */
final class OpenMeteoCommercial implements WeatherProvider
{
    use AsksByHttp;

    private const DAILY = ['weather_code', 'temperature_2m_max', 'temperature_2m_min', 'precipitation_sum', 'precipitation_probability_max', 'wind_speed_10m_max', 'relative_humidity_2m_mean'];

    public static function key(): string
    {
        return 'open_meteo';
    }

    public static function needsKey(): bool
    {
        return true;
    }

    public function forecast(float $lat, float $lng, int $days): array
    {
        $data = $this->ask([
            'latitude' => $lat, 'longitude' => $lng, 'daily' => implode(',', self::DAILY), 'timezone' => 'Asia/Dhaka',
            'forecast_days' => min(16, max(1, $days)), 'temperature_unit' => 'celsius', 'wind_speed_unit' => 'kmh', 'precipitation_unit' => 'mm', 'apikey' => $this->apiKey,
        ]);
        $daily = is_array($data['daily'] ?? null) ? $data['daily'] : [];
        $told = [];

        foreach (is_array($daily['time'] ?? null) ? array_values($daily['time']) : [] as $i => $day) {
            $of = fn (string $name) => is_array($daily[$name] ?? null) ? ($daily[$name][$i] ?? null) : null;

            if (! is_string($day) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1 || ! is_numeric($of('weather_code'))) {
                continue;
            }

            $told[] = new DayForecast($day, self::figure($of('temperature_2m_min'), -20, 60), self::figure($of('temperature_2m_max'), -20, 60), self::figure($of('precipitation_sum'), 0, 2000),
                self::percent($of('precipitation_probability_max')), self::figure($of('wind_speed_10m_max'), 0, 400), self::percent($of('relative_humidity_2m_mean')), self::code((int) $of('weather_code')));
        }

        return $told === [] ? throw new WeatherException('odd_answer') : $told;
    }

    public function alerts(): array
    {
        return [];
    }

    /** The weather code of the WMO as one of our words. */
    public static function code(int $wmo): string
    {
        return match (true) {
            $wmo <= 1 => DayForecast::CLEAR,
            $wmo <= 3 => DayForecast::CLOUD,
            in_array($wmo, [45, 48], true) => DayForecast::FOG,
            in_array($wmo, [65, 67, 82], true) => DayForecast::HEAVY_RAIN,
            $wmo >= 95 && $wmo <= 99 => DayForecast::STORM,
            $wmo >= 51 && $wmo <= 86 => DayForecast::RAIN,
            default => DayForecast::CLOUD,
        };
    }
}
