<?php

namespace App\Modules\Payroll\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payroll\Requests\PayrollSettingsRequest;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M79.04, M79.05, M79.08 The owner's rules for pay. Added by hand (batch 19). */
class PayrollSettingsController extends Controller
{
    public function edit(): View
    {
        return view('payroll::settings.edit', ['settings' => PayrollSettings::of(CurrentBusiness::get())]);
    }

    public function update(PayrollSettingsRequest $request): RedirectResponse
    {
        PayrollSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.payroll_settings.edit')->with('success', __('payroll.done.settings'));
    }
}
