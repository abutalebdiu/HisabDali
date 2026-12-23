<?php

namespace App\Modules\Weather\Support\Providers;

use App\Modules\Weather\Support\DayForecast;
use App\Modules\Weather\Support\WeatherException;
use Carbon\CarbonImmutable;

/**
 * M28.01 OpenWeather "One Call 3.0": 8 days, and warnings of the government
 * where there are any. 1,000 calls a day are free, each one after that costs
 * money: the most calls a day are a setting of the admin.
 * Added by hand (batch 25).
 */
final class OpenWeather implements WeatherProvider
{
    use AsksByHttp;

    /** @var list<array{event: string, sender: string, until: ?string}> */
    private array $alerts = [];

    public static function key(): string
    {
        return 'openweather';
    }

    public static function needsKey(): bool
    {
        return true;
    }

    public function forecast(float $lat, float $lng, int $days): array
    {
        $this->alerts = [];
        $data = $this->ask(['lat' => $lat, 'lon' => $lng, 'exclude' => 'current,minutely,hourly', 'units' => 'metric', 'appid' => $this->apiKey]);
        $told = [];

        foreach (is_array($data['daily'] ?? null) ? $data['daily'] : [] as $day) {
            $id = is_array($day) ? ($day['weather'][0]['id'] ?? null) : null;

            if (! is_numeric($id) || ! is_numeric($day['dt'] ?? null)) {
                continue;
            }

            $wind = self::figure($day['wind_speed'] ?? null, 0, 110);
            $chance = self::figure(is_numeric($day['pop'] ?? null) ? $day['pop'] * 100 : null, 0, 100);
            $told[] = new DayForecast(CarbonImmutable::createFromTimestamp((int) $day['dt'], 'Asia/Dhaka')->toDateString(),
                self::figure($day['temp']['min'] ?? null, -20, 60), self::figure($day['temp']['max'] ?? null, -20, 60),
                // "rain" is only there on a day with rain.
                self::figure($day['rain'] ?? 0, 0, 2000), $chance === null ? null : (int) round($chance),
                // Metres in a second to kilometres in an hour.
                $wind === null ? null : round((float) $day['wind_speed'] * 3.6, 1), self::percent($day['humidity'] ?? null), self::code((int) $id));
        }

        foreach (is_array($data['alerts'] ?? null) ? array_slice($data['alerts'], 0, 5) : [] as $alert) {
            $text = fn (string $name) => is_string($alert[$name] ?? null) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($alert[$name]))), 0, 120) : '';

            if (is_array($alert) && $text('event') !== '') {
                $this->alerts[] = ['event' => $text('event'), 'sender' => $text('sender_name'), 'until' => is_numeric($alert['end'] ?? null) ? CarbonImmutable::createFromTimestamp((int) $alert['end'])->utc()->toIso8601String() : null];
            }
        }

        return $told === [] ? throw new WeatherException('odd_answer') : array_slice($told, 0, max(1, $days));
    }

    public function alerts(): array
    {
        return $this->alerts;
    }

    /** The condition id of OpenWeather as one of our words. */
    public static function code(int $id): string
    {
        return match (true) {
            $id >= 200 && $id < 300, in_array($id, [771, 781], true) => DayForecast::STORM,
            in_array($id, [502, 503, 504, 522], true) => DayForecast::HEAVY_RAIN,
            $id >= 300 && $id < 700 => DayForecast::RAIN,
            in_array($id, [701, 741], true) => DayForecast::FOG,
            $id === 800, $id === 801 => DayForecast::CLEAR,
            default => DayForecast::CLOUD,
        };
    }
}
