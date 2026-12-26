<?php

namespace App\Modules\TailorSms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\TailorSms\Requests\TailorSmsRequest;
use App\Modules\TailorSms\Support\ReadySettings;
use App\Modules\TailorSms\Support\ReadySms;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M62.03 The SMS switch of a tailor: what it costs at most, limits, words. Added by hand (batch 37). */
class TailorSmsSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('tailor_sms::settings', ['business' => $business, 'set' => ReadySettings::of($business), 'cost' => ReadySms::cost($business), 'used' => ReadySms::used($business), 'empty' => ReadySettings::emptySince($business) !== null, 'locale' => ReadySettings::locale($business)]);
    }

    public function update(TailorSmsRequest $request): RedirectResponse
    {
        ReadySettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.tailor_sms.settings')->with('success', __('tailor_sms.done.'.($request->boolean('sms') ? 'sms_on' : 'sms_off')));
    }
}
