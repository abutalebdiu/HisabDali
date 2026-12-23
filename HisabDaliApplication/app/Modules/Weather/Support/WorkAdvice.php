<?php

namespace App\Modules\Weather\Support;

use App\Modules\Weather\Support\DayForecast as Day;

/**
 * M28.01 Is a day good for a piece of work? ok, care (possible, but look
 * twice) or no, with the reason in one sentence. The limits are settings of
 * the admin (WeatherSettings). It speaks about the weather only:
 * whether the crop needs the work is not decided here.
 *
 * It takes the kinds below and the kinds of work of a crop cycle
 * (Activity: pesticide, sowing, transplanting ...). For work the weather
 * says nothing about, and for a day nobody told anything about, "known" is
 * false: then show no advice at all. Added by hand (batch 25).
 */
final class WorkAdvice
{
    public const OK = 'ok';

    public const CARE = 'care';

    public const NO = 'no';

    public const KINDS = ['spraying', 'fertilizer', 'irrigation', 'sowing', 'harvest', 'drying'];

    private const ALIASES = ['pesticide' => 'spraying', 'seedbed' => 'sowing', 'transplanting' => 'sowing', 'harvesting' => 'harvest', 'cutting' => 'harvest'];

    /** The kind the rules know, or null. */
    public static function kind(string $activityType): ?string
    {
        $kind = self::ALIASES[$activityType] ?? $activityType;

        return in_array($kind, self::KINDS, true) ? $kind : null;
    }

    /**
     * @param  list<Day>  $days
     * @param  string  $day  Y-m-d
     * @return array{level: string, reason: ?string, known: bool}
     */
    public static function of(string $activityType, array $days, string $day): array
    {
        $kind = self::kind($activityType);
        $byDate = [];
        foreach ($days as $one) {
            $byDate[$one->date] = $one;
        }

        $today = $byDate[$day] ?? null;
        if ($kind === null || $today === null || ($today->rain_mm === null && $today->rain_chance === null)) {
            return ['level' => self::OK, 'reason' => null, 'known' => false];
        }

        $next = $byDate[date('Y-m-d', strtotime($day.' +1 day'))] ?? null;
        [$level, $why, $of] = self::judge($kind, $today, $next) + [2 => null];

        return ['level' => $level, 'reason' => $why === null ? null : (string) __('weather.why.'.$why, self::words($of ?? $today)), 'known' => true];
    }

    /** @return array{0: string, 1: ?string, 2?: ?Day} level, key of lang weather.why, the day the figures come from */
    private static function judge(string $kind, Day $d, ?Day $next): array
    {
        $x = fn (string $key) => (float) WeatherSettings::get($key);
        $chance = (float) ($d->rain_chance ?? 0);
        $mm = (float) ($d->rain_mm ?? 0);
        $wind = (float) ($d->wind_kmh ?? 0);
        // Rain is likely: the chance says so, or, where no chance is told, the amount does.
        $likely = fn (Day $of) => ($of->rain_chance ?? -1) >= $x('rain_no') || ($of->rain_chance === null && (float) $of->rain_mm >= $x('rain_mm'));
        $wet = $mm >= $x('rain_mm') && ($d->rain_chance === null || $chance >= $x('rain_care'));
        $pours = fn (Day $of) => (float) ($of->rain_mm ?? 0) >= $x('wash_mm') && ($of->rain_chance === null || $of->rain_chance >= $x('rain_care'));

        // In a storm nobody stands in the field, whatever the work is.
        if ($d->warning === 'storm') {
            return [self::NO, 'storm'];
        }

        $found = match ($kind) {
            'spraying' => match (true) {
                $likely($d) || $wet => [self::NO, 'spray_rain'],
                $wind >= $x('wind_no') => [self::NO, 'spray_wind'],
                $wind >= $x('wind_care') => [self::CARE, 'spray_breeze'],
                $chance >= $x('rain_care') => [self::CARE, 'spray_maybe'],
                default => [self::OK, 'spray_ok'],
            },
            'fertilizer' => match (true) {
                $pours($d) => [self::NO, 'fertilizer_wash'],
                $next !== null && $pours($next) => [self::CARE, 'fertilizer_next', $next],
                $likely($d) || $wet => [self::CARE, 'fertilizer_rain'],
                default => [self::OK, 'fertilizer_ok'],
            },
            'irrigation' => match (true) {
                $wet => [self::NO, 'irrigation_rain'],
                $next !== null && $likely($next) && (float) $next->rain_mm >= $x('rain_mm') => [self::CARE, 'irrigation_next', $next],
                $likely($d) => [self::CARE, 'irrigation_maybe'],
                default => [self::OK, 'irrigation_ok'],
            },
            'sowing' => match (true) {
                $pours($d) => [self::NO, 'sowing_wash'],
                $next !== null && $pours($next) => [self::CARE, 'sowing_next', $next],
                $d->min !== null && $d->min <= $x('cold') => [self::CARE, 'sowing_cold'],
                $likely($d) => [self::CARE, 'sowing_rain'],
                default => [self::OK, 'sowing_ok'],
            },
            'harvest' => match (true) {
                $likely($d) || $wet => [self::NO, 'harvest_rain'],
                $next !== null && $pours($next) => [self::CARE, 'harvest_next', $next],
                $chance >= $x('rain_care') => [self::CARE, 'harvest_maybe'],
                default => [self::OK, 'harvest_ok'],
            },
            'drying' => match (true) {
                $likely($d) || $wet => [self::NO, 'drying_rain'],
                $chance >= $x('rain_care') => [self::CARE, 'drying_maybe'],
                $d->code === Day::FOG => [self::CARE, 'drying_fog'],
                ($d->humidity ?? 0) >= $x('humidity_care') => [self::CARE, 'drying_damp'],
                default => [self::OK, 'drying_ok'],
            },
        };

        // Thunder is told on many days of the rains without a storm coming of it: the work may go on, with an eye on the sky.
        return $d->code === Day::STORM && $found[0] === self::OK ? [self::CARE, 'thunder'] : $found;
    }

    /** @return array<string, string> */
    private static function words(Day $d): array
    {
        return ['chance' => Day::show($d->rain_chance), 'rain' => Day::show($d->rain_mm), 'wind' => Day::show($d->wind_kmh), 'min' => Day::show($d->min), 'humidity' => Day::show($d->humidity),
            // "বৃষ্টির সম্ভাবনা ৭০%" or, when no chance is told, "প্রায় ১২ মিমি বৃষ্টি".
            'rainy' => (string) ($d->rain_chance !== null ? __('weather.why.rain_chance', ['chance' => Day::show($d->rain_chance)]) : __('weather.why.rain_amount', ['rain' => Day::show($d->rain_mm)]))];
    }
}
