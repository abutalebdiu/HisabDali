<?php

namespace App\Modules\PriceOffers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Requests\PriceOfferSettingsRequest;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M16.05 The rules of bargaining for all shops, with counts of the last 30 days; what a buyer and a shop talk about is not shown. Added by hand (batch 17). */
class AdminOfferController extends Controller
{
    public function edit(): View
    {
        $counts = PriceOffer::query()->where('opened_at', '>=', now()->subDays(30))->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total', 'state')->all();

        return view('price_offers::admin.settings', ['settings' => PriceOfferSettings::all(), 'defaults' => PriceOfferSettings::defaults(), 'counts' => $counts]);
    }

    public function update(PriceOfferSettingsRequest $request): RedirectResponse
    {
        PriceOfferSettings::save($request->values());

        return redirect()->route('admin.price_offers.settings')->with('success', __('price_offer.settings.saved'));
    }
}
