<?php

namespace App\Modules\Weather\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Weather\Support\Forecasts;
use App\Modules\Weather\Support\PlaceForecast;
use App\Modules\Weather\Support\Places;
use App\Modules\Weather\Support\Services;
use App\Modules\Weather\Support\WeatherSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\Locations;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M28.01 The weather of the farm (/panel/weather): its own place, the places
 * of plots elsewhere (?place=), another district (?district=). It shows what
 * is kept; when nothing is there, the next run of the job fetches it. Added
 * by hand (batch 25).
 */
class WeatherController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $home = Places::ofBusiness($business);
        $tabs = Places::elsewhere($business, $home);
        $asked = fn (string $name) => is_string($request->query($name)) ? mb_substr($request->query($name), 0, 60) : '';
        $district = array_key_exists($asked('district'), Locations::districts()) ? $asked('district') : null;
        $spot = $district !== null ? Places::ofDistrict($district) : ($tabs[$asked('place')]['spot'] ?? $home ?? (array_values($tabs)[0]['spot'] ?? null));
        $on = Services::isOn();
        $forecast = $on ? Forecasts::at($spot) : null;

        if ($on && $spot !== null && $this->isOld($forecast)) {
            Places::want($spot);
        }

        return view('weather::panel.index', [
            'on' => $on, 'spot' => $spot, 'home' => $home, 'tabs' => $tabs, 'district' => $district, 'forecast' => $forecast,
            'names' => $spot === null || $district !== null ? [] : ($tabs[$spot->key]['names'] ?? []),
            'past' => $on ? Forecasts::past($spot, 7) : collect(),
            'trouble' => $on && $forecast === null && Services::row(Services::chosen())->isPaused(),
            'districts' => array_map(fn (array $d) => app()->getLocale() === 'en' ? $d['en'] : $d['bn'], Locations::districts()),
        ]);
    }

    private function isOld(?PlaceForecast $forecast): bool
    {
        return $forecast === null || $forecast->fetched_at->lte(now()->subHours((int) WeatherSettings::get('every_hours')));
    }
}
