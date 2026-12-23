<?php

namespace App\Modules\ServiceCatalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Requests\ServiceSettingsRequest;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceChanges\Support\FeeExample;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M81.01 to M81.05 The rules of booking a service (/admin/settings/services): times, limits of prices, SMS; (M81.14) commission, fees, cancelling, changing the time, codes, joining. Added by hand (batch 22, batch 23). */
class ServiceSettingsController extends Controller
{
    public function edit(): View
    {
        return view('service_catalog::admin.settings', [
            'settings' => ServiceSettings::all(), 'defaults' => ServiceSettings::defaults(), 'smsReady' => CodeSms::ready(),
            'onlineReady' => Gateways::forOrder() !== [],
            // Before it is saved: "show me what comes of it" sends the form back with its figures.
            'example' => session('service_example') ?? FeeExample::of(ServiceSettings::all()), 'tried' => session()->has('service_example'),
            'kinds' => ServiceCategory::query()->orderBy('position')->orderBy('name_en')->get(),
            'smsToday' => ServiceSms::query()->where('status', 'sent')->where('sent_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->count(),
        ]);
    }

    public function update(ServiceSettingsRequest $request): RedirectResponse
    {
        if ($request->boolean('try')) {
            return redirect()->to(route('admin.services.settings').'#commission')->withInput($request->except(['try', '_token', '_method']))->with('service_example', FeeExample::of($request->values()));
        }

        ServiceSettings::save($request->values());

        return redirect()->route('admin.services.settings')->with('success', __('service_settings.saved'));
    }
}
