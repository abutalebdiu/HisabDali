<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Requests\FeeSettingsRequest;
use App\Modules\Billing\Support\FeeSettings;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

/**
 * M32.09 Fee system settings (platform admin), /admin/billing/settings.
 * Added by hand (a settings page like the shop rules, not a generated
 * CRUD): the switch, trial and grace days, invoice mode, always-free
 * modules, the plan prices and the multi-business discount. Every save
 * needs a reason and is audited with old and new values; switching the fee
 * system on starts the trial of every business without one.
 */
class FeeSettingsController extends Controller
{
    public function edit(): View
    {
        $counts = [];
        try {
            $counts = BusinessSubscription::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all();
        } catch (Throwable) {
            // Table not migrated yet.
        }

        return view('billing::billing_settings.edit', [
            'settings' => FeeSettings::all(),
            'defaults' => FeeSettings::defaults(),
            'moduleOptions' => FeeSettings::freeModuleOptions(),
            'counts' => $counts,
        ]);
    }

    public function update(FeeSettingsRequest $request): RedirectResponse
    {
        $wasOn = FeeSettings::enabled();
        $started = FeeSettings::save($request->valuesToSave(), (string) $request->input('change_reason'));

        $message = match (true) {
            ! $wasOn && FeeSettings::enabled() => __('billing_settings.msg.turned_on', ['count' => Display::number((string) $started)]),
            $wasOn && ! FeeSettings::enabled() => __('billing_settings.msg.turned_off'),
            default => __('billing_settings.msg.saved'),
        };

        return redirect()->route('admin.billing_settings.edit')->with('success', $message);
    }
}
