<?php

namespace App\Modules\LaundrySms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LaundrySms\Requests\LaundrySmsRequest;
use App\Modules\LaundrySms\Support\ReadySettings;
use App\Modules\LaundrySms\Support\ReadySms;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M43.06 The SMS switch of a laundry: what it costs at most, limits, days, words. Added by hand (batch 27). */
class LaundrySmsSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('laundry_sms::settings', ['business' => $business, 'set' => ReadySettings::of($business), 'cost' => ReadySms::cost($business), 'used' => ReadySms::used($business), 'empty' => ReadySettings::emptySince($business) !== null, 'locale' => ReadySettings::locale($business)]);
    }

    public function update(LaundrySmsRequest $request): RedirectResponse
    {
        ReadySettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.laundry_sms.settings')->with('success', __('laundry_sms.done.'.($request->boolean('sms') ? 'sms_on' : 'sms_off')));
    }
}
