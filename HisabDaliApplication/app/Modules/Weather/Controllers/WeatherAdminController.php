<?php

namespace App\Modules\Weather\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Weather\Models\WeatherPlace;
use App\Modules\Weather\Requests\WeatherServiceRequest;
use App\Modules\Weather\Requests\WeatherSettingsRequest;
use App\Modules\Weather\Support\Fetching;
use App\Modules\Weather\Support\Places;
use App\Modules\Weather\Support\Services;
use App\Modules\Weather\Support\WeatherException;
use App\Modules\Weather\Support\WeatherRules;
use App\Modules\Weather\Support\WeatherSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M28.01 The weather service (/admin/weather): which one, its key, the switch, a test, the limits and the places. A key once saved is never shown again. Added by hand (batch 25). */
class WeatherAdminController extends Controller
{
    public function index(): View
    {
        $chosen = Services::chosen();
        $needed = WeatherPlace::query()->where('needed_at', '>=', now()->subHours(3))->count();

        return view('weather::admin.index', [
            'on' => Services::isOn(), 'chosen' => $chosen, 'row' => Services::row($chosen), 'today' => Services::callsToday($chosen),
            'services' => array_combine(Services::choices(), array_map(Services::hasKey(...), Services::choices())),
            'settings' => WeatherSettings::all(), 'defaults' => WeatherSettings::defaults(),
            'needed' => $needed, 'need' => $needed * (int) ceil(24 / max(1, (int) WeatherSettings::get('every_hours'))),
            'places' => WeatherPlace::query()->with(['district', 'upazila'])
                ->orderByRaw('greatest(needed_at, wanted_at) desc nulls last')->orderBy('spot')->paginate(50)->withQueryString(),
        ]);
    }

    public function service(WeatherServiceRequest $request): RedirectResponse
    {
        try {
            Services::save((string) $request->validated('service'), $request->boolean('on'), $request->validated('api_key'), $request->boolean('forget'));
        } catch (WeatherException $e) {
            // The key is never sent back to the page.
            return redirect()->route('admin.weather.index')->withInput($request->except('api_key'))->withErrors([$e->field => $e->userMessage()]);
        }

        // So that the first forecasts do not wait for the hour.
        Places::collect();

        return redirect()->route('admin.weather.index')->with('success', __('weather_admin.choose.saved'));
    }

    public function settings(WeatherSettingsRequest $request): RedirectResponse
    {
        WeatherSettings::save($request->values());

        return redirect()->route('admin.weather.index')->with('success', __('weather_admin.settings.saved'));
    }

    public function test(Request $request): RedirectResponse
    {
        $key = in_array($request->input('service'), Services::choices(), true) ? (string) $request->input('service') : Services::chosen();
        $name = __('weather_admin.services.'.$key.'.name');

        try {
            $day = WeatherRules::read(Fetching::test($key));
        } catch (WeatherException $e) {
            return redirect()->route('admin.weather.index')->with('error', __('weather_admin.test.failed', ['why' => $e->userMessage()]));
        }

        return redirect()->route('admin.weather.index')->with('success', __('weather_admin.test.worked', ['service' => $name,
            'what' => __('weather.card.now', ['code' => $day->codeLabel(), 'min' => $day::show($day->min), 'max' => $day::show($day->max)])]));
    }
}
