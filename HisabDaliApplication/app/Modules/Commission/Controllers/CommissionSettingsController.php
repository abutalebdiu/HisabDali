<?php

namespace App\Modules\Commission\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commission\Models\CommissionRule;
use App\Modules\Commission\Requests\CommissionSettingsRequest;
use App\Modules\Commission\Support\CommissionSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M18.02, M18.09, M18.12 The commission settings (/admin/commission/settings). Added by hand (batch 14). */
class CommissionSettingsController extends Controller
{
    public function edit(): View
    {
        return view('commission::settings.edit', [
            'settings' => CommissionSettings::all(),
            'defaults' => CommissionSettings::defaults(),
            'hasRule' => CommissionRule::query()->on(Carbon::now('Asia/Dhaka')->toDateString())->exists(),
        ]);
    }

    public function update(CommissionSettingsRequest $request): RedirectResponse
    {
        CommissionSettings::save($request->values(), (string) $request->validated('change_reason'));

        return redirect()->route('admin.commission_settings.edit')->with('success', __('commission_settings.saved'));
    }
}
