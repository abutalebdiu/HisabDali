<?php

namespace App\Modules\PressRates\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PressRates\Requests\PressSettingsRequest;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\Rates;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M46.02 All rates of a press on one page, what it reckons on top, and samples to start from (names and sizes, never a price). Added by hand (batch 28). */
class PressRateController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();

        return view('press_rates::rates.index', ['lists' => collect(Rates::LISTS)->map(fn ($class, string $list) => Rates::of($business, $list)), 'set' => PressSettings::of($business)]);
    }

    public function settings(): View
    {
        return view('press_rates::rates.settings', ['set' => PressSettings::of(CurrentBusiness::get())]);
    }

    public function saveSettings(PressSettingsRequest $request): RedirectResponse
    {
        PressSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.press_rates.index')->with('success', __('press_rates.done.settings'));
    }

    public function samples(): View
    {
        $business = CurrentBusiness::get();

        return view('press_rates::rates.samples', ['lists' => collect(Rates::LISTS)->map(fn ($class, string $list) => array_map(fn (array $row) => ['row' => $row, 'there' => Rates::has($business, $list, $row)], Rates::samples($list)))]);
    }

    public function takeSamples(Request $request): RedirectResponse
    {
        $picked = array_map(fn ($keys) => array_values(array_filter((array) $keys, is_string(...))), array_intersect_key($request->all(), Rates::LISTS));

        if (array_filter($picked) === []) {
            return back()->withErrors(['samples' => __('press_rates.errors.samples')]);
        }

        try {
            $n = Rates::fromSamples(CurrentBusiness::get(), $picked);
        } catch (PressException $e) {
            return back()->withErrors(['samples' => $e->userMessage()]);
        }

        return redirect()->route('panel.press_rates.index')->with('success', __('press_rates.done.samples', ['n' => Display::number($n)]));
    }
}
