<?php

namespace App\Modules\Rentals\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Rentals\Models\RentalRate;
use App\Modules\Rentals\Requests\RateRequest;
use App\Modules\Rentals\Requests\RentalSettingsRequest;
use App\Modules\Rentals\Support\Rates;
use App\Modules\Rentals\Support\RentalSettings;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M39.01 The rules of a business for renting out, and the rates of its vehicles. Added by hand (batch 24). */
class RentalSettingsController extends Controller
{
    public function edit(): View
    {
        return view('rentals::settings.edit', ['settings' => RentalSettings::of(CurrentBusiness::get())]);
    }

    public function update(RentalSettingsRequest $request): RedirectResponse
    {
        RentalSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.rentals.settings')->with('success', __('rentals.done.settings'));
    }

    public function rates(): View
    {
        $business = CurrentBusiness::get();

        return view('rentals::settings.rates', ['vehicles' => Vehicles::query($business)->orderBy('assets.code')->paginate(50), 'rates' => Rates::all((string) $business->getKey())]);
    }

    public function rate(string $vehicle): View
    {
        $business = CurrentBusiness::get();
        $asset = self::vehicle($vehicle);
        $all = Rates::all((string) $business->getKey());

        return view('rentals::settings.rate', ['vehicle' => $asset, 'own' => $all[(string) $asset?->getKey()] ?? array_fill_keys(RentalRate::FIELDS, null), 'usual' => $asset === null ? [] : ($all[''] ?? [])]);
    }

    public function saveRate(RateRequest $request, string $vehicle): RedirectResponse
    {
        Rates::save(CurrentBusiness::get(), self::vehicle($vehicle), $request->values(), (string) $request->user()->getKey());

        return redirect()->route('panel.rentals.rates')->with('success', __('rentals.done.rates'));
    }

    /** The word "usual" is the business itself. */
    private static function vehicle(string $given): ?Asset
    {
        return $given === 'usual' ? null : Vehicles::query(CurrentBusiness::get())->findOrFail($given);
    }
}
