<?php

namespace App\Modules\Weather\Support\Providers;

use App\Modules\Weather\Support\DayForecast;
use Carbon\CarbonImmutable;

/** M28.01 Made-up weather for a local copy and the tests: the same place and day always get the same answer, nothing goes out. Never on the live site (Services::choices); the pages call it "নমুনা". Added by hand (batch 25). */
final class FakeWeather implements WeatherProvider
{
    public static function key(): string
    {
        return 'fake';
    }

    public static function needsKey(): bool
    {
        return false;
    }

    public function forecast(float $lat, float $lng, int $days): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $told = [];

        for ($i = 0; $i < $days; $i++) {
            $day = $today->addDays($i);
            $chance = abs(crc32($day->toDateString().'|'.$lat.'|'.$lng)) % 100;
            $rain = $chance < 40 ? 0.0 : round(($chance - 35) * 0.9, 1);
            $told[] = new DayForecast($day->toDateString(), 18.0 + $chance % 7, 27.0 + $chance % 8, $rain, $chance, 6.0 + $chance % 20, 60 + $chance % 35,
                match (true) {
                    $chance >= 92 => DayForecast::STORM, $rain >= 44 => DayForecast::HEAVY_RAIN, $chance >= 55 => DayForecast::RAIN, $chance >= 25 => DayForecast::CLOUD, default => DayForecast::CLEAR
                });
        }

        return $told;
    }

    public function alerts(): array
    {
        return [];
    }
}
