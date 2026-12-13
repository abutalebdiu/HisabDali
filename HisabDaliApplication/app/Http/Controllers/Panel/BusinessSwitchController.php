<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Business switcher in the top bar (FR-UI-15, FR-M02.03-R01): open another
 * business the person is an active member of. The role of that business
 * applies from the next page.
 */
class BusinessSwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $id = (string) $request->input('business_id');
        $membership = $request->user()->activeMemberships()->with('business')->where('business_id', $id)->first();

        abort_if($membership === null, 404);

        $request->session()->put(CurrentBusiness::SESSION_KEY, $membership->business_id);

        return redirect()->route('panel.home')->with('success', __('panel.switched', ['name' => $membership->business->name]));
    }
}
