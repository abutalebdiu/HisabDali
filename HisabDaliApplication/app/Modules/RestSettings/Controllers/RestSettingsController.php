<?php

namespace App\Modules\RestSettings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\RestSettings\Requests\RestSettingsRequest;
use App\Modules\RestSettings\Support\RestSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M82.05 /panel/rest_settings: does VAT apply, does a service charge apply. Added by hand (batch 46). */
class RestSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();
        $own = RestSettings::of($business);

        return view('rest_settings::edit', [
            'own' => $own, 'vat' => RestSettings::vat($business),
            'fixed' => $own['service_kind'] === 'fixed' ? Money::toTaka($own['service_figure']) : null,
            'percent' => $own['service_kind'] === 'percent' ? RestSettings::percentText($own['service_figure']) : null,
        ]);
    }

    public function update(RestSettingsRequest $request): RedirectResponse
    {
        RestSettings::save(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

        return redirect()->route('panel.rest_settings.edit')->with('success', __('rest_settings.saved'));
    }
}
