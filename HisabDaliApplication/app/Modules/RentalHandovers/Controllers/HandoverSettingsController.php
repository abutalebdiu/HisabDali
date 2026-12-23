<?php

namespace App\Modules\RentalHandovers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\RentalHandovers\Requests\HandoverSettingsRequest;
use App\Modules\RentalHandovers\Support\HandoverSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M39.02 The rules of the business for handing over vehicles. Added by hand (batch 24). */
class HandoverSettingsController extends Controller
{
    public function edit(): View
    {
        return view('rental_handovers::settings.edit', ['settings' => HandoverSettings::of(CurrentBusiness::get())]);
    }

    public function update(HandoverSettingsRequest $request): RedirectResponse
    {
        HandoverSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.rental_handovers.settings')->with('success', __('rental_handovers.done.settings'));
    }
}
