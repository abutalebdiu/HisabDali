<?php

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\HrHoliday;
use App\Modules\Hr\Models\HrShift;
use App\Modules\Hr\Requests\HrSettingsRequest;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M79.02 The owner's rules for attendance: weekly days off, how late is half a day, own check-in. Added by hand (batch 18). */
class HrSettingsController extends Controller
{
    public function edit(): View
    {
        return view('hr::settings.edit', [
            'settings' => HrSettings::of(CurrentBusiness::get()),
            'shifts' => HrShift::query()->where('active', true)->orderBy('starts_at')->get(),
            'holidays' => HrHoliday::query()->where('day', '>=', Employees::today())->orderBy('day')->limit(5)->get(),
        ]);
    }

    public function update(HrSettingsRequest $request): RedirectResponse
    {
        HrSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.hr_settings.edit')->with('success', __('hr_attendance.done.settings'));
    }
}
