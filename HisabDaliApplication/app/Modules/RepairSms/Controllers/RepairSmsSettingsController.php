<?php

namespace App\Modules\RepairSms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\RepairSms\Requests\RepairSmsRequest;
use App\Modules\RepairSms\Support\ReadySettings;
use App\Modules\RepairSms\Support\ReadySms;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M63.03 The SMS switch of the repairs: what it costs at most, limits, words. Added by hand (batch 38). */
class RepairSmsSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('repair_sms::settings', ['business' => $business, 'set' => ReadySettings::of($business), 'cost' => ReadySms::cost($business), 'used' => ReadySms::used($business), 'empty' => ReadySettings::emptySince($business) !== null, 'locale' => ReadySettings::locale($business)]);
    }

    public function update(RepairSmsRequest $request): RedirectResponse
    {
        ReadySettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.repair_sms.settings')->with('success', __('repair_sms.done.'.($request->boolean('sms') ? 'sms_on' : 'sms_off')));
    }
}
