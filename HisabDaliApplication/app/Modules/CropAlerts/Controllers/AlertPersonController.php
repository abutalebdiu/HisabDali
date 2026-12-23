<?php

namespace App\Modules\CropAlerts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CropAlerts\Models\CropAlertPerson;
use App\Modules\CropAlerts\Requests\AlertPersonRequest;
use App\Modules\CropAlerts\Support\AlertException;
use App\Modules\CropAlerts\Support\AlertPeople;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;

/** M28.02 Who gets the alerts by SMS. Added by hand (batch 25). */
class AlertPersonController extends Controller
{
    public function store(AlertPersonRequest $request): RedirectResponse
    {
        try {
            $person = AlertPeople::add(CurrentBusiness::get(), (string) $request->validated('who'), $request->boolean('agrees'), $request->user());
        } catch (AlertException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.crop_alerts.settings')->withFragment('people')->with('success', __('crop_alerts.done.person_added', ['name' => $person->name()]));
    }

    public function destroy(CropAlertPerson $person): RedirectResponse
    {
        AlertPeople::remove($person, CurrentBusiness::get());

        return redirect()->route('panel.crop_alerts.settings')->withFragment('people')->with('success', __('crop_alerts.done.person_removed'));
    }
}
