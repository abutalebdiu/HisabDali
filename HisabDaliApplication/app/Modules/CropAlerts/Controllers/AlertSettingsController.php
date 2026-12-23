<?php

namespace App\Modules\CropAlerts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CropAlerts\Requests\AlertSettingsRequest;
use App\Modules\CropAlerts\Support\AlertPeople;
use App\Modules\CropAlerts\Support\AlertSettings;
use App\Modules\CropAlerts\Support\AlertSms;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M28.02 Which alerts come, when, and whether SMS go out; what those can cost stands above the switch. Added by hand (batch 25). */
class AlertSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = mb_substr(trim((string) $request->query('q')), 0, 60);

        return view('crop_alerts::settings.edit', [
            'set' => AlertSettings::of($business), 'cost' => AlertSms::cost($business), 'people' => AlertPeople::of($business),
            'choices' => AlertPeople::choices($business, $search), 'search' => $search, 'empty' => AlertSettings::emptySince($business) !== null,
        ]);
    }

    public function update(AlertSettingsRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        AlertSettings::save($business, $request->values());

        if ($request->values()['sms'] !== 1) {
            AlertSms::stop($business);
        }

        return redirect()->route('panel.crop_alerts.settings')->with('success', __('crop_alerts.done.settings'));
    }
}
