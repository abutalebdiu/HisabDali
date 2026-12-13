<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Modules\Profile\Support\BusinessSwitch;
use App\Modules\Profile\Support\MyBusinesses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Business switcher in the top bar (FR-UI-15, FR-M02.03-R01, M01.04): open
 * another business the person is an active member of. The role of that
 * business applies from the next page.
 *
 * Batch 8 (M01.04), changed by hand: the switch itself is
 * App\Modules\Profile\Support\BusinessSwitch (remembers the choice in the
 * session and users.last_business_id, clears the permission answers, no
 * audit unless config profile.audit_switch). The message is MSG-M01.04-01
 * "এখন দেখছেন: {business}". A JSON caller gets the business row of
 * GET /account/api/me/businesses instead of a redirect.
 */
class BusinessSwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse|JsonResponse
    {
        $membership = BusinessSwitch::to($request->user(), (string) $request->input('business_id'), $request->session());

        abort_if($membership === null, 404);

        $message = __('my_businesses.switched', ['business' => $membership->business->name]);

        if ($request->expectsJson()) {
            return response()->json(['business' => MyBusinesses::row($membership, $request->user()), 'message' => $message]);
        }

        return redirect()->route('panel.home')->with('success', $message);
    }
}
