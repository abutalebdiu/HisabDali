<?php

namespace App\Modules\SystemHealth\Controllers;

use App\Http\Controllers\Controller;
use App\Models\PlatformAdmin;
use App\Modules\SystemHealth\Requests\MonitorSettingsRequest;
use App\Modules\SystemHealth\Support\AlertRules;
use App\Modules\SystemHealth\Support\MonitorSettings;
use App\Modules\SystemHealth\Support\StepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * M26.03 and M26.02 alert settings: thresholds of every rule, the on-call
 * admins, repeat and silence limits (PG-D03 groups "Monitoring" and
 * "Backup alerts"). Added by hand (a settings page like the fee settings,
 * kept in this module because PG-D03's registry of M24.01 is not built).
 * Every save needs a reason and a fresh authenticator code (step-up) and is
 * audited with old and new values (admin.setting.updated).
 */
class MonitorSettingsController extends Controller
{
    public function edit(): View
    {
        return view('system_health::system_health.settings', [
            'settings' => MonitorSettings::all(),
            'defaults' => MonitorSettings::defaults(),
            'rules' => AlertRules::RULES,
            'admins' => PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->orderBy('name')->get(['user_id', 'name']),
        ]);
    }

    public function update(MonitorSettingsRequest $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();

        if (! StepUp::verify($admin, (string) $request->validated('code'))) {
            return back()->withErrors(['code' => __('system_health.restore_errors.step_up')])->withInput($request->except('code'));
        }

        MonitorSettings::save($request->valuesToSave(), (string) $request->validated('change_reason'), $admin);

        return redirect()->route('admin.system_health.settings')->with('success', __('system_health.settings.saved'));
    }
}
