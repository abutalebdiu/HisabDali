<?php

namespace App\Modules\BigListings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BigListings\Requests\BigSettingsRequest;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\BigListings\Support\BigTerms;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M15.14 The admin's rules of vehicles and big machines. Added by hand (batch 17). */
class BigSettingsController extends Controller
{
    public function edit(): View
    {
        return view('big_listings::admin.settings', ['settings' => BigSettings::all(), 'defaults' => BigSettings::defaults(), 'fee' => BigTerms::fee()]);
    }

    public function update(BigSettingsRequest $request): RedirectResponse
    {
        BigSettings::save($request->values());

        return redirect()->route('admin.big_listings.settings')->with('success', __('big_listings.msg.settings'));
    }
}
