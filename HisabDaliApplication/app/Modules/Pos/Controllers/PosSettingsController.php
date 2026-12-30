<?php

namespace App\Modules\Pos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\MedGoods\Support\MedSettings;
use App\Modules\Pos\Requests\PosSettingsRequest;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The owner's POS settings (core.business.settings.update), kept in
 * businesses.settings as pos_* keys and read through
 * PosSettings::forBusiness. Written by hand (batch 10).
 */
class PosSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('pos::pos.settings', [
            'shiftRequired' => (bool) PosSettings::forBusiness($business, 'shift_required'),
            'shiftTolerance' => Money::toTaka((int) PosSettings::forBusiness($business, 'shift_tolerance_paisa')),
            'autoPrint' => (bool) PosSettings::forBusiness($business, 'auto_print'),
            'offlineEnabled' => (bool) PosSettings::forBusiness($business, 'offline_enabled'),
            'receiptLots' => ModuleSwitch::on($business, 'M83') ? MedSettings::receiptLots($business) : null, // batch 46 (M83.03)
        ]);
    }

    public function update(PosSettingsRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $before = (array) $business->settings;
        $mine = $request->settings();

        $business->forceFill(['settings' => [...$before, ...$mine]])->save();

        Audit::record('commerce.pos.settings.updated', $business,
            summary: __('pos.settings.audit', [], 'bn'),
            changes: Audit::compare(array_intersect_key($before, $mine), $mine),
            business: $business);

        return redirect()->route('panel.pos.settings')->with('success', __('pos.settings.saved'));
    }
}
