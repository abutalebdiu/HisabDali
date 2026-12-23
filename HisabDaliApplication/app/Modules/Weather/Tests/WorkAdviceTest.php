<?php

namespace App\Modules\Weather\Tests;

use App\Models\Activity;
use App\Modules\Weather\Support\DayForecast;
use App\Modules\Weather\Support\WeatherRules;
use App\Modules\Weather\Support\WeatherSettings;
use App\Modules\Weather\Support\WorkAdvice;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M28.01 Which day suits which work, and which day is a danger, by the starting limits and by changed ones. Added by hand (batch 25). */
class WorkAdviceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        WeatherSettings::fake();
    }

    protected function tearDown(): void
    {
        WeatherSettings::fake(null);
        parent::tearDown();
    }

    /** @param array<string, mixed> $over */
    private static function day(array $over = [], string $date = '2026-12-20'): DayForecast
    {
        return new DayForecast(...$over + ['date' => $date, 'min' => 18.0, 'max' => 28.0, 'rain_mm' => 0.0, 'rain_chance' => 5, 'wind_kmh' => 8.0, 'humidity' => 65, 'code' => 'clear']);
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: ?array<string, mixed>, 3: string, 4: string}> */
    public static function cases(): array
    {
        $rain = ['rain_mm' => 8.0, 'rain_chance' => 70, 'code' => 'rain'];
        $pours = ['rain_mm' => 30.0, 'rain_chance' => 80, 'code' => 'rain'];

        return [
            'spraying on a calm dry day' => ['spraying', [], null, 'ok', 'বৃষ্টি ও জোরে'],
            'spraying in rain' => ['spraying', $rain, null, 'no', '৭০%'],
            'spraying in rain without a chance told' => ['spraying', ['rain_mm' => 8.0, 'rain_chance' => null], null, 'no', 'প্রায় ৮ মিমি'],
            'spraying in strong wind' => ['spraying', ['wind_kmh' => 25.0], null, 'no', '২৫ কিমি'],
            'spraying in some wind' => ['spraying', ['wind_kmh' => 16.0], null, 'care', '১৬ কিমি'],
            'spraying when it may rain' => ['spraying', ['rain_chance' => 30], null, 'care', '৩০%'],
            'fertilizer before a downpour' => ['fertilizer', $pours, null, 'no', '৩০ মিমি'],
            'fertilizer the day before one' => ['fertilizer', [], $pours, 'care', 'পরের দিন'],
            'fertilizer in light rain' => ['fertilizer', $rain, null, 'care', '৭০%'],
            'fertilizer on a dry day' => ['fertilizer', [], [], 'ok', 'ধুয়ে যাওয়ার মতো'],
            'water when rain comes' => ['irrigation', $rain, null, 'no', '৮ মিমি'],
            'water the day before rain' => ['irrigation', [], $rain, 'care', 'এক দিন'],
            'water on a dry day' => ['irrigation', [], [], 'ok', 'জমির রস'],
            'sowing before a downpour' => ['sowing', $pours, null, 'no', '৩০ মিমি'],
            'sowing in the cold' => ['sowing', ['min' => 9.0], null, 'care', '৯°'],
            'cutting in rain' => ['harvest', $rain, null, 'no', '৭০%'],
            'cutting the day before a downpour' => ['harvest', [], $pours, 'care', 'আজই ঘরে'],
            'drying in rain' => ['drying', $rain, null, 'no', '৭০%'],
            'drying in fog' => ['drying', ['code' => 'fog'], null, 'care', 'কুয়াশার'],
            'drying in damp air' => ['drying', ['humidity' => 90], null, 'care', '৯০%'],
            'drying in the sun' => ['drying', [], null, 'ok', 'তেমন বলা নেই'],
            'any work in a storm' => ['irrigation', ['rain_chance' => 80, 'code' => 'storm'], null, 'no', 'ঝড়'],
            'work on a day with perhaps a thunder' => ['irrigation', ['rain_chance' => 20, 'code' => 'storm'], null, 'care', 'মেঘ ডাকতে'],
        ];
    }

    #[DataProvider('cases')]
    public function test_the_advice(string $kind, array $day, ?array $next, string $level, string $words): void
    {
        $days = [WeatherRules::read(self::day($day)), ...($next === null ? [] : [WeatherRules::read(self::day($next, '2026-12-21'))])];
        $advice = WorkAdvice::of($kind, $days, '2026-12-20');
        $this->assertSame([$level, true], [$advice['level'], $advice['known']]);
        $this->assertStringContainsString($words, $advice['reason']);
        app()->setLocale('en');
        $english = WorkAdvice::of($kind, $days, '2026-12-20')['reason'];
        $this->assertDoesNotMatchRegularExpression('/weather\.|:[a-z]|[ঀ-৿]/u', $english);
    }

    public function test_the_kinds_of_work_of_a_crop_cycle(): void
    {
        $this->assertSame(['land_preparation' => null, 'seedbed' => 'sowing', 'sowing' => 'sowing', 'transplanting' => 'sowing', 'irrigation' => 'irrigation', 'fertilizer' => 'fertilizer', 'pesticide' => 'spraying', 'weeding' => null, 'other' => null],
            array_combine(Activity::CROP_TYPES, array_map(WorkAdvice::kind(...), Activity::CROP_TYPES)));
        $unknown = ['level' => 'ok', 'reason' => null, 'known' => false];
        $this->assertSame($unknown, WorkAdvice::of('weeding', [self::day()], '2026-12-20'));
        $this->assertSame($unknown, WorkAdvice::of('spraying', [self::day()], '2026-12-25'), 'No word about a day nobody told anything about');
        $this->assertSame($unknown, WorkAdvice::of('spraying', [self::day(['rain_mm' => null, 'rain_chance' => null])], '2026-12-20'));
        $this->assertSame($unknown, WorkAdvice::of('spraying', [], '2026-12-20'));
    }

    public function test_the_limits_are_settings(): void
    {
        WeatherSettings::fake(['wind_no' => 12, 'wind_care' => 10, 'rain_no' => 90, 'rain_care' => 80]);
        $this->assertSame('no', WorkAdvice::of('spraying', [self::day(['wind_kmh' => 13.0])], '2026-12-20')['level']);
        $this->assertSame('ok', WorkAdvice::of('drying', [self::day(['rain_chance' => 70])], '2026-12-20')['level']);
        WeatherSettings::fake(['heavy_mm' => 20, 'cold' => 15, 'heat' => 30, 'storm_wind' => 40]);
        $warn = fn (array $over) => WeatherRules::read(self::day($over))->warning;
        $this->assertSame(['heavy_rain', null, 'cold', 'heat', 'storm', 'fog', null], [$warn(['rain_mm' => 20.0, 'rain_chance' => 60]), $warn(['rain_mm' => 20.0, 'rain_chance' => 5]), $warn(['min' => 15.0]), $warn(['max' => 30.0]), $warn(['wind_kmh' => 41.0]), $warn(['code' => 'fog']), $warn([])]);
    }

    public function test_every_danger_has_a_sentence(): void
    {
        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (DayForecast::WARNINGS as $warning) {
                $text = self::day(['warning' => $warning])->warningText();
                $this->assertDoesNotMatchRegularExpression('/weather\.|:[a-z]/', $text);
                $this->assertStringNotContainsString('নিশ্চিত', $text);
            }
        }
    }
}
