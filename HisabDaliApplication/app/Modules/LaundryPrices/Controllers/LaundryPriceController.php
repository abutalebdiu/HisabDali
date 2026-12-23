<?php

namespace App\Modules\LaundryPrices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Models\Item;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\LaundryPrices\Requests\LaundryPricesRequest;
use App\Modules\LaundryPrices\Requests\LaundrySettingsRequest;
use App\Modules\LaundryPrices\Support\Catalog;
use App\Modules\LaundryPrices\Support\LaundryException;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\Prices;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M43.02 Prices of a laundry: the page of all prices, names to start from, the price list on paper, the rules. Added by hand (batch 27). */
class LaundryPriceController extends Controller
{
    /** Garments down, kinds of work across; who may set prices writes in it. */
    public function index(): View
    {
        $business = CurrentBusiness::get();
        [$kilos, $works] = Catalog::works($business)->partition(fn (LaundryWork $w) => $w->byKilo());

        return view('laundry_prices::prices.index', ['garments' => Catalog::garments($business), 'works' => $works->values(), 'kilos' => $kilos->values(), 'prices' => Prices::table($business), 'rules' => Prices::rules($business)]);
    }

    public function save(LaundryPricesRequest $request): RedirectResponse
    {
        $n = Prices::save(CurrentBusiness::get(), $request->prices());

        return redirect()->route('panel.laundry_prices.index')->with('success', __($n > 0 ? 'laundry_prices.done.prices' : 'laundry_prices.done.prices_none', ['n' => Display::number($n)]));
    }

    public function samples(): View
    {
        $business = CurrentBusiness::get();
        $have = fn ($rows) => $rows->flatMap(fn ($r) => [$r->key, Item::normalizeName((string) $r->name_bn)])->filter()->flip()->all();

        return view('laundry_prices::prices.samples', ['lists' => [
            'works' => ['rows' => (array) LaundrySettings::get('works'), 'have' => $have(Catalog::works($business, true))],
            'garments' => ['rows' => (array) LaundrySettings::get('garments'), 'have' => $have(Catalog::garments($business, true))],
        ]]);
    }

    public function takeSamples(Request $request): RedirectResponse
    {
        $keys = fn (string $name) => array_values(array_filter((array) $request->input($name, []), 'is_string'));

        if ($keys('garments') === [] && $keys('works') === []) {
            return back()->withErrors(['samples' => __('laundry_prices.errors.samples')]);
        }

        try {
            $n = Catalog::fromSamples(CurrentBusiness::get(), $keys('garments'), $keys('works'), (string) $request->user()->getKey());
        } catch (LaundryException $e) {
            return back()->withErrors(['samples' => $e->userMessage()]);
        }

        return redirect()->route('panel.laundry_prices.index')->with('success', __($n > 0 ? 'laundry_prices.done.samples' : 'laundry_prices.done.samples_none', ['n' => Display::number($n)]));
    }

    /** The price list to hang up. */
    public function print(): View
    {
        $business = CurrentBusiness::get();

        return view('laundry_prices::prices.print', Prices::sheet($business) + ['business' => $business, 'rules' => Prices::rules($business)]);
    }

    public function settings(): View
    {
        return view('laundry_prices::prices.settings', ['settings' => LaundrySettings::of(CurrentBusiness::get()), 'rules' => Prices::rules(CurrentBusiness::get())]);
    }

    public function saveSettings(LaundrySettingsRequest $request): RedirectResponse
    {
        LaundrySettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.laundry_prices.settings')->with('success', __('laundry_prices.done.settings'));
    }
}
