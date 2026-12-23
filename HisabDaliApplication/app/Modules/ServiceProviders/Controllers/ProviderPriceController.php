<?php

namespace App\Modules\ServiceProviders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Requests\ProviderPricesRequest;
use App\Modules\ServiceProviders\Requests\ProviderRatesRequest;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceProviders\Support\ProviderRules;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M81.02 /panel/service_prices: which services, a price for every option, and the list of labour and parts. Added by hand (batch 22). */
class ProviderPriceController extends Controller
{
    public function index(): View
    {
        $provider = Providers::of(CurrentBusiness::get());

        return view('service_providers::panel.prices', [
            'provider' => $provider, 'groups' => $provider === null ? collect() : Catalog::items()->groupBy('service_category_id'),
            'offers' => $provider === null ? collect() : $provider->offers()->with('prices')->get()->keyBy(fn (ServiceOffer $o) => (string) $o->service_item_id),
            'kinds' => $provider === null || ! $provider->isActive() ? collect() : ProviderChecks::kinds($provider),
            'rates' => $provider?->rates()->get() ?? collect(), 'blank' => (int) ProviderRules::get('rates_blank'),
        ]);
    }

    public function save(ProviderPricesRequest $request): RedirectResponse
    {
        $count = Offers::save($request->provider(), $request->items(), $request->rows());

        return redirect()->route('panel.service_prices.index')->with('success', __('service_providers.done.'.($count > 0 ? 'prices' : 'prices_none'), ['count' => Display::number($count)]));
    }

    public function rates(ProviderRatesRequest $request): RedirectResponse
    {
        Offers::saveRates($request->provider(), $request->rows());

        return redirect()->to(route('panel.service_prices.index').'#rates')->with('success', __('service_providers.done.rates'));
    }
}
