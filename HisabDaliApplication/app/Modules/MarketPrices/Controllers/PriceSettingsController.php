<?php

namespace App\Modules\MarketPrices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MarketPrices\Requests\PriceSettingsRequest;
use App\Modules\MarketPrices\Support\PriceSettings;
use App\Modules\MarketPrices\Support\Sources\PriceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M29.01 The rules of collecting prices (/admin/market_prices/settings). Added by hand (batch 25). */
class PriceSettingsController extends Controller
{
    public function edit(): View
    {
        return view('market_prices::admin.settings', ['settings' => PriceSettings::all(), 'service' => PriceService::source() !== null]);
    }

    public function update(PriceSettingsRequest $request): RedirectResponse
    {
        PriceSettings::save($request->validated());

        return redirect()->route('admin.market_prices.settings')->with('success', __('market_prices.done.settings'));
    }
}
