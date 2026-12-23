<?php

namespace App\Modules\Weather\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Weather\Support\DayForecast;
use App\Modules\Weather\Support\Forecasts;

/** M28.01 Dashboard card "আবহাওয়া": today and tomorrow at the place of the business, a danger in red. Not shown when nothing is known. Reads only. Added by hand (batch 25). */
final class WeatherCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $forecast = Forecasts::forBusiness($b);

        if ($forecast === null) {
            return ['rows' => [], 'empty' => true];
        }

        $today = now('Asia/Dhaka')->toDateString();
        $url = route('panel.weather.index');
        $rows = array_map(fn (DayForecast $d) => [
            'title' => __($d->date === $today ? 'weather.today' : 'weather.tomorrow').': '.__('weather.card.now', ['code' => $d->codeLabel(), 'min' => DayForecast::show($d->min), 'max' => DayForecast::show($d->max)]),
            'sub' => implode(' · ', array_filter([
                $d->warning !== null ? $d->warningText() : ($d->rain_chance === null ? null : __('weather.card.rain', ['chance' => DayForecast::show($d->rain_chance)])),
                $forecast->stale ? __('weather.card.stale') : null, $forecast->isSample() ? __('weather.sample') : null,
            ])),
            'url' => $url, 'tone' => $d->warning !== null ? 'bad' : null,
        ], array_values(array_filter($forecast->days, fn (DayForecast $d) => $d->date === $today || $d->date === now('Asia/Dhaka')->addDay()->toDateString())));

        return ['rows' => $rows, 'empty' => $rows === [], 'more' => $rows === [] ? null : __('weather.card.more'), 'more_url' => $url];
    }
}
