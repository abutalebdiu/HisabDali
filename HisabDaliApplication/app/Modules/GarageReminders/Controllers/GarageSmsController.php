<?php

namespace App\Modules\GarageReminders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GarageReminders\Requests\GarageSmsRequest;
use App\Modules\GarageReminders\Support\Consents;
use App\Modules\GarageReminders\Support\GarageSms;
use App\Modules\GarageReminders\Support\SmsRules;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M84.05 SMS of a garage: the two switches with what they cost at most, the limits, the words, and what a customer said about SMS. Added by hand (batch 47). */
class GarageSmsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('garage_reminders::sms', ['business' => $business, 'set' => SmsRules::of($business), 'cost' => GarageSms::cost($business), 'used' => GarageSms::used($business), 'empty' => SmsRules::emptySince($business) !== null, 'locale' => SmsRules::locale($business)]);
    }

    public function update(GarageSmsRequest $request): RedirectResponse
    {
        SmsRules::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.garage_sms.settings')->with('success', __('garage_sms.done.saved'));
    }

    public function consent(Request $request, string $party): RedirectResponse
    {
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $who = Consents::set(CurrentBusiness::get(), $party, $yes, (string) $request->user()->getKey());

        return back()->with('success', __('garage_sms.done.'.($yes ? 'yes' : 'no'), ['name' => $who->name]));
    }
}
