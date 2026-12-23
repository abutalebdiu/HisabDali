<?php

namespace App\Modules\StaffLeaving\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HrLeave\Support\LeaveKinds;
use App\Modules\StaffLeaving\Requests\LeavingSettingsRequest;
use App\Modules\StaffLeaving\Support\LeavingRules;
use App\Modules\StaffLeaving\Support\LeavingSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M79.11 The rules of a business for people who leave, beside what we read in the law (/panel/staff_leaving/settings). Added by hand (batch 26). */
class LeavingSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();
        LeaveKinds::ensure($business);

        return view('staff_leaving::leavings.settings', [
            'settings' => ['wage_allowances' => LeavingSettings::of($business)['wage_allowances'] ?? \App\Modules\StaffFunds\Support\FundSettings::of($business)['gratuity_allowances']] + LeavingSettings::of($business), 'law' => LeavingRules::law(), 'confirmed' => LeavingSettings::isConfirmed($business), 'allowances' => LeavingSettingsRequest::allowances(),
            // Leave without a limit or without pay has nothing left to pay.
            'kinds' => LeaveKinds::of($business)->filter(fn ($k) => $k->paid && ($k->days_a_year !== null || $k->worked_days !== null))->mapWithKeys(fn ($k) => [(string) $k->id => $k->name])->all(),
        ]);
    }

    public function update(LeavingSettingsRequest $request): RedirectResponse
    {
        LeavingSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.staff_leaving.settings')->with('success', __('staff_leaving.settings.saved'));
    }
}
