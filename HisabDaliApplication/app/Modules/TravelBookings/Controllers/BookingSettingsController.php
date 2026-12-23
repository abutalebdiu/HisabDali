<?php

namespace App\Modules\TravelBookings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\TravelBookings\Requests\BookingSettingsRequest;
use App\Modules\TravelBookings\Support\BookingSettings;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Vat\Support\VatSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M44.03 When a journey becomes income and the notice about instalments (/panel/travel_bookings/settings). Added by hand (batch 27). */
class BookingSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('travel_bookings::settings', ['settings' => BookingSettings::of($business), 'vat' => VatSettings::own($business)['enabled']]);
    }

    public function update(BookingSettingsRequest $request): RedirectResponse
    {
        TravelSettings::save(CurrentBusiness::get(), $request->validated());

        return redirect()->route('panel.travel_bookings.settings')->with('success', __('travel_bookings.done.settings'));
    }
}
