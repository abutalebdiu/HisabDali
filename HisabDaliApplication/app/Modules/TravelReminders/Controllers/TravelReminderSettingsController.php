<?php

namespace App\Modules\TravelReminders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\TravelReminders\Requests\TravelReminderRequest;
use App\Modules\TravelReminders\Support\ReminderSettings;
use App\Modules\TravelReminders\Support\TellSms;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M44.06 The days of the reminders and the SMS switch of an agency: what it costs at most, limits, words. Added by hand (batch 28). */
class TravelReminderSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('travel_reminders::settings', ['business' => $business, 'set' => ReminderSettings::of($business), 'cost' => TellSms::cost($business), 'used' => TellSms::used($business), 'empty' => ReminderSettings::emptySince($business) !== null, 'locale' => ReminderSettings::locale($business)]);
    }

    public function update(TravelReminderRequest $request): RedirectResponse
    {
        ReminderSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.travel_reminders.settings')->with('success', __('travel_reminders.done.'.($request->boolean('sms') ? 'sms_on' : 'sms_off')));
    }
}
