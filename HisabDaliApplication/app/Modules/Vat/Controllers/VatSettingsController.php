<?php

namespace App\Modules\Vat\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vat\Requests\VatSettingsRequest;
use App\Modules\Vat\Support\VatRates;
use App\Modules\Vat\Support\VatSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M13.18 VAT settings, owner only (core.business.settings.update). Saved
 * in businesses.settings: "bin" (shared with the print header, package
 * C's PrintLayout) and "vat" => [enabled, registration,
 * prices_include_vat, purchase_vat, default_rate_id, signer_name,
 * signer_title]. Switching VAT on also adds the two VAT accounts and the
 * default rates when they are missing. Written by hand.
 */
class VatSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('vat::settings.edit', [
            'own' => VatSettings::own($business),
            'bin' => VatSettings::bin($business),
            'rates' => $this->rates($business),
            'registrations' => collect(VatSettings::REGISTRATIONS)->mapWithKeys(fn ($r) => [$r => __('vat.registrations.'.$r)])->all(),
        ]);
    }

    public function update(VatSettingsRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validated();
        $userId = (string) $request->user()->getKey();

        DB::transaction(function () use ($business, $data, $userId) {
            $vat = [
                'enabled' => (bool) $data['enabled'],
                'registration' => (string) $data['registration'],
                'prices_include_vat' => (bool) $data['prices_include_vat'],
                'purchase_vat' => (bool) $data['purchase_vat'],
                'default_rate_id' => $data['default_rate_id'] ?? null,
                'signer_name' => filled($data['signer_name'] ?? null) ? $data['signer_name'] : null,
                'signer_title' => filled($data['signer_title'] ?? null) ? $data['signer_title'] : null,
            ];
            // Batch 46 (M82.05): the settings page of a restaurant writes the same way.
            VatSettings::store($business, $vat, $data['bin'] ?? null, $vat['enabled'] ? fn () => VatRates::ensureDefaults($business, $userId) : null);
        });

        return redirect()->route('panel.vat.settings')->with('success', __('vat.settings.saved'));
    }

    /** The usual rates from config (default_rates), added when the business has none yet. */
    public function addDefaultRates(\Illuminate\Http\Request $request): RedirectResponse
    {
        $added = VatRates::ensureDefaults(CurrentBusiness::get(), (string) $request->user()->getKey());

        return redirect()->route('panel.vat_rates.index')->with('success', __('vat.rates_added', ['count' => \App\Support\Display::number($added)]));
    }

    /** Active rates of the business, id => label, for the default-rate picker. */
    private function rates($business): array
    {
        return VatRate::query()->where('business_id', $business->getKey())->where('active', true)
            ->orderByDesc('percent')->orderBy('name')->get()
            ->mapWithKeys(fn (VatRate $r) => [(string) $r->getKey() => $r->optionLabel()])->all();
    }
}
