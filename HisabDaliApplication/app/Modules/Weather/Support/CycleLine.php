<?php

namespace App\Modules\Weather\Support;

use App\Models\Operation;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;

/** M28.01 The line about rain on the page of a crop cycle, for whoever may see the forecast. Reads only. Added by hand (batch 25). */
final class CycleLine
{
    private const PAST = 7;

    private const NEXT = 3;

    /** @return array{place: string, words: list<string>, url: string, sample: bool}|null */
    public static function of(Operation $cycle): ?array
    {
        $business = CurrentBusiness::get();

        if ($business === null || in_array($cycle->status, OperationSettings::finalStatuses(), true)
            || ! Services::isOn() || ! ModuleSwitch::on($business, 'M28') || ! Access::allows('agri.weather.forecast.view')) {
            return null;
        }

        $spot = ($cycle->asset === null ? null : Places::ofAsset($cycle->asset)) ?? Places::ofBusiness($business);
        $forecast = Forecasts::at($spot);
        $past = Forecasts::past($spot, self::PAST)->whereNotNull('rain_mm');
        $words = [];

        if ($past->isNotEmpty()) {
            $words[] = self::words('past', $past->sum('rain_mm'), $past->count());
        }

        $next = collect(array_slice($forecast?->days ?? [], 0, self::NEXT))->whereNotNull('rain_mm');
        if ($next->isNotEmpty() && ! $forecast->stale) {
            $words[] = self::words('next', $next->sum('rain_mm'), $next->count());
        }

        return $words === [] ? null : ['place' => $spot->label(), 'words' => $words, 'sample' => (bool) $forecast?->isSample(),
            'url' => route('panel.weather.index', $spot->key === Places::ofBusiness($business)?->key ? [] : ['place' => $spot->key])];
    }

    private static function words(string $key, float $rain, int $days): string
    {
        return (string) __('weather.cycle.'.$key.($rain < 1 ? '_dry' : ''), ['days' => DayForecast::show($days), 'rain' => DayForecast::show($rain)]);
    }
}
