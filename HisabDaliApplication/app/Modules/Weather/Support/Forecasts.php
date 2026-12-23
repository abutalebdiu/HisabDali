<?php

namespace App\Modules\Weather\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Weather\Models\WeatherDay;
use App\Modules\Weather\Models\WeatherPlace;
use App\Modules\Weather\Support\Providers\FakeWeather;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M28.01 The forecast for other parts: reads only what is kept here, never
 * calls a service, so it can stand on any page and in any job. Null when the
 * weather is off, the place is not known or nothing was told yet about today
 * or later. Whether the business has M28 on is for the caller to look at.
 * Added by hand (batch 25).
 */
final class Forecasts
{
    public static function forBusiness(Business $business): ?PlaceForecast
    {
        return Services::isOn() ? self::at(Places::ofBusiness($business)) : null;
    }

    /** The place of a plot (or pond, animal ...); without one of its own, the place of the business. */
    public static function forAsset(Asset $plot): ?PlaceForecast
    {
        return Services::isOn() ? self::at(Places::ofAsset($plot)) : null;
    }

    /** Many plots at once: each upazila is looked up once. Load "district" and "upazila" with them. @param iterable<Asset> $assets @return array<string, ?PlaceForecast> by id of the asset */
    public static function forAssets(iterable $assets): array
    {
        $out = $byPlace = [];

        foreach ($assets as $asset) {
            $pair = $asset->district_id === null ? 'b:'.$asset->business_id : $asset->district_id.'|'.$asset->upazila_id;
            array_key_exists($pair, $byPlace) || $byPlace[$pair] = self::forAsset($asset);
            $out[(string) $asset->getKey()] = $byPlace[$pair];
        }

        return $out;
    }

    public static function at(?Spot $spot): ?PlaceForecast
    {
        if ($spot === null || ! Services::isOn()) {
            return null;
        }

        $place = WeatherPlace::query()->where('spot', $spot->key)->first();

        // Made-up days of a trial are never shown once a real service is chosen.
        if ($place?->fetched_at === null || ($place->service === FakeWeather::key() && Services::chosen() !== FakeWeather::key())) {
            return null;
        }

        $days = WeatherDay::query()->where('weather_place_id', $place->getKey())->where('day', '>=', Services::today())
            ->where('told_on', $place->fetched_at->timezone('Asia/Dhaka')->toDateString())->orderBy('day')->limit((int) WeatherSettings::get('days'))->get();

        if ($days->isEmpty()) {
            return null;
        }

        return new PlaceForecast(
            $spot->label(), CarbonImmutable::parse($place->fetched_at),
            $place->fetched_at->lt(now()->subHours((int) WeatherSettings::get('every_hours') * (int) WeatherSettings::get('stale_times'))),
            $days->map(fn (WeatherDay $d) => WeatherRules::read($d->told()))->values()->all(), (string) $place->getKey(), (string) $place->service,
            collect((array) $place->alerts)->filter(fn ($a) => is_array($a) && filled($a['event'] ?? null) && (blank($a['until'] ?? null) || CarbonImmutable::parse($a['until'])->isFuture()))
                ->map(fn (array $a) => trim($a['event'].(filled($a['sender'] ?? null) ? ' ('.$a['sender'].')' : '')))->values()->all(),
        );
    }

    /**
     * What had been said about the last days, newest first: for each day the
     * last forecast told before it was over. It is what was told, not what
     * was measured; say so wherever it stands.
     *
     * @return Collection<int, DayForecast>
     */
    public static function past(?Spot $spot, int $days): Collection
    {
        if ($spot === null || ! Services::isOn()) {
            return collect();
        }

        $today = CarbonImmutable::parse(Services::today());

        return WeatherDay::query()->select('weather_days.*')->join('weather_places as p', 'p.id', '=', 'weather_days.weather_place_id')->where('p.spot', $spot->key)
            ->whereBetween('day', [$today->subDays($days)->toDateString(), $today->subDay()->toDateString()])
            // Not a forecast of days before, and no made-up one beside a real service.
            ->whereRaw('told_on >= day - 1')->when(Services::chosen() !== FakeWeather::key(), fn ($q) => $q->where('weather_days.service', '<>', FakeWeather::key()))
            ->orderByDesc('day')->orderByDesc('told_on')->get()->unique(fn (WeatherDay $d) => $d->day->toDateString())->map(fn (WeatherDay $d) => WeatherRules::read($d->told()))->values();
    }
}
