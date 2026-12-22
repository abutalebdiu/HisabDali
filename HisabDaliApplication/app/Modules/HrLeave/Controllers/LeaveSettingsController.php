<?php

namespace App\Modules\HrLeave\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HrLeave\Requests\LeaveSettingsRequest;
use App\Modules\HrLeave\Support\LeaveKinds;
use App\Modules\HrLeave\Support\LeaveSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M79.03 The owner's rules about leave. Added by hand (batch 19). */
class LeaveSettingsController extends Controller
{
    public function edit(): View
    {
        LeaveKinds::ensure(CurrentBusiness::get());

        return view('hr_leave::leaves.settings', ['settings' => LeaveSettings::of(CurrentBusiness::get()), 'kinds' => LeaveKinds::of(CurrentBusiness::get(), onlyActive: false)]);
    }

    public function update(LeaveSettingsRequest $request): RedirectResponse
    {
        LeaveSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.hr_leave.settings')->with('success', __('hr_leave.done.settings'));
    }
}
