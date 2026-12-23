<?php

namespace App\Modules\ServiceCatalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceCatalog\Requests\ServiceSettingsRequest;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M81.01 to M81.05 The rules of booking a service (/admin/settings/services): times, limits of prices, SMS. What comes with money (M81.14) is not here yet. Added by hand (batch 22). */
class ServiceSettingsController extends Controller
{
    public function edit(): View
    {
        return view('service_catalog::admin.settings', [
            'settings' => ServiceSettings::all(), 'defaults' => ServiceSettings::defaults(), 'smsReady' => CodeSms::ready(),
            'smsToday' => ServiceSms::query()->where('status', 'sent')->where('sent_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->count(),
        ]);
    }

    public function update(ServiceSettingsRequest $request): RedirectResponse
    {
        ServiceSettings::save($request->values());

        return redirect()->route('admin.services.settings')->with('success', __('service_settings.saved'));
    }
}
