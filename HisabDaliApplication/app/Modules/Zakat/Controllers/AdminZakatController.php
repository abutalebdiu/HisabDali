<?php

namespace App\Modules\Zakat\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Zakat\Requests\ZakatSettingsRequest;
use App\Modules\Zakat\Support\ZakatSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M13.19 The admin's one page about zakat; nobody's sheet can be seen from here. Added by hand (batch 26). */
class AdminZakatController extends Controller
{
    public function edit(): View
    {
        return view('zakat::admin.settings', ['settings' => ZakatSettings::all()]);
    }

    public function update(ZakatSettingsRequest $request): RedirectResponse
    {
        ZakatSettings::save($request->values());

        return redirect()->route('admin.zakat.settings')->with('success', __('zakat.admin.saved'));
    }
}
