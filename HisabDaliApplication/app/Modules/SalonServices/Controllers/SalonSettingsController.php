<?php

namespace App\Modules\SalonServices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SalonServices\Requests\SalonSettingsRequest;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M42.01 Opening hours, closed days and booking rules of a salon. Added by hand (batch 26). */
class SalonSettingsController extends Controller
{
    public function edit(): View
    {
        $settings = SalonSettings::of(CurrentBusiness::get());
        $today = Carbon::now('Asia/Dhaka')->toDateString();

        return view('salon_services::settings', ['settings' => $settings, 'closed' => array_values(array_filter((array) $settings['closed'], fn ($d) => $d >= $today))]);
    }

    public function update(SalonSettingsRequest $request): RedirectResponse
    {
        SalonSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.salon_services.settings')->with('success', __('salon_services.done.settings'));
    }
}
