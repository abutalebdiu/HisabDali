<?php

namespace App\Modules\Weather\Support;

use App\Support\Display;
use InvalidArgumentException;

/**
 * M28.01 What was told about one day at one place. A value that the service
 * did not tell is null, never 0. "code" is what the day looks like,
 * "warning" the danger found by WeatherRules (one of WARNINGS) or null.
 * Added by hand (batch 25).
 */
final readonly class DayForecast
{
    public const CLEAR = 'clear';

    public const CLOUD = 'cloud';

    public const RAIN = 'rain';

    public const HEAVY_RAIN = 'heavy_rain';

    public const STORM = 'storm';

    public const FOG = 'fog';

    public const CODES = [self::CLEAR, self::CLOUD, self::RAIN, self::HEAVY_RAIN, self::STORM, self::FOG];

    /** The worst first. */
    public const WARNINGS = ['storm', 'heavy_rain', 'cold', 'heat', 'fog'];

    /**
     * @param  string  $date  Y-m-d, a day in Bangladesh
     * @param  ?float  $min  °C
     * @param  ?float  $max  °C
     * @param  ?float  $rain_mm  the whole day
     * @param  ?int  $rain_chance  0 to 100
     * @param  ?float  $wind_kmh  the strongest of the day
     * @param  ?int  $humidity  0 to 100
     */
    public function __construct(
        public string $date,
        public ?float $min = null,
        public ?float $max = null,
        public ?float $rain_mm = null,
        public ?int $rain_chance = null,
        public ?float $wind_kmh = null,
        public ?int $humidity = null,
        public string $code = self::CLOUD,
        public ?string $warning = null,
    ) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ! in_array($code, self::CODES, true) || ($warning !== null && ! in_array($warning, self::WARNINGS, true))) {
            throw new InvalidArgumentException('Not a day of a forecast.');
        }
    }

    public function with(string $code, ?string $warning): self
    {
        return new self($this->date, $this->min, $this->max, $this->rain_mm, $this->rain_chance, $this->wind_kmh, $this->humidity, $code, $warning);
    }

    public function codeLabel(): string
    {
        return (string) __('weather.codes.'.$this->code);
    }

    /** The danger as a sentence with its figure, or null. */
    public function warningText(): ?string
    {
        return $this->warning === null ? null : (string) __('weather.warnings.'.$this->warning, [
            'rain' => self::show($this->rain_mm), 'wind' => self::show($this->wind_kmh), 'min' => self::show($this->min), 'max' => self::show($this->max),
        ]);
    }

    /** "৩২": a figure for reading, "?" when it was not told. */
    public static function show(float|int|null $value): string
    {
        return $value === null ? '?' : Display::number((int) round($value));
    }
}
