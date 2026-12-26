<?php

namespace App\Modules\MillRuns\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MillRuns\Support\Kilos;
use App\Modules\MillRuns\Support\MillKinds;
use App\Modules\MillRuns\Support\MillSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M61 What the business does: it mills, it stores sacks, or both; and what is usually taken off a maund. Added by hand (batch 37). */
class MillSettingsController extends Controller
{
    public function edit(): View
    {
        $b = CurrentBusiness::get();
        $off = MillSettings::usualOff($b);

        return view('mill_runs::settings', ['does' => MillKinds::of($b), 'off' => $off === null ? null : Kilos::plain($off), 'maund' => Kilos::maund($b)]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['off_per_maund' => is_string($request->input('off_per_maund')) ? BanglaInput::number($request->input('off_per_maund')) : null]);
        $data = $request->validate(['does' => ['required', ...FieldRules::oneOf([...MillKinds::ALL, 'both'])], 'off_per_maund' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:20']], [], (array) __('mill_runs.settings.fields'));
        $b = CurrentBusiness::get();
        $before = MillKinds::of($b);
        MillSettings::save($b, $data['does'] === 'both' ? MillKinds::ALL : [$data['does']], blank($data['off_per_maund'] ?? null) ? null : (string) $data['off_per_maund']);
        Audit::record('agri.rice_mill.settings.updated', $b, summary: (string) __('mill_runs.audit.settings', [], 'bn'), changes: ['does' => [implode(',', $before), implode(',', MillKinds::of($b))]], business: $b);

        return redirect()->route('panel.mill_settings.edit')->with('success', __('mill_runs.settings.saved'));
    }
}
