<?php

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Billing\Support\Subscriptions;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens a business for the panel (FR-M02.03-02 step 1, FR-M02.03-R01): the
 * one picked last (session), else the person's first active membership.
 * Someone with no business is sent to the "শুরু করুন" step to make one or
 * join one. A business that was closed, or a membership that was stopped,
 * is never opened.
 */
class OpenBusiness
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $memberships = $user->activeMemberships()->with(['business', 'role'])->get();

        if ($memberships->isEmpty()) {
            return redirect()->route('register.setup')->with('status', __('panel.no_business'));
        }

        // ?business= from "open panel" on the account page, else the last one opened.
        $wanted = $request->query('business') ?: $request->session()->get(CurrentBusiness::SESSION_KEY) ?: $user->getAttribute('last_business_id');
        /** @var Membership $membership */
        $membership = $memberships->firstWhere('business_id', $wanted) ?? $memberships->first();

        $request->session()->put(CurrentBusiness::SESSION_KEY, $membership->business_id);
        CurrentBusiness::set($membership->business, $membership);

        View::share('currentBusiness', $membership->business);
        View::share('currentMembership', $membership);
        View::share('myBusinesses', $memberships->pluck('business'));

        // M32.06 / M32.10: a limited business keeps viewing and export; new entries stop. Never while the fee system is off.
        // Batch 11: the lists are in config hisabdali.billing (limited_routes, limited_form_routes).
        if ((! $request->isMethodSafe() || $request->routeIs(...(array) BillingSettings::get('limited_form_routes')))
            && Subscriptions::limited($membership->business)
            && ! $request->routeIs(...(array) BillingSettings::get('limited_routes'))) {
            // The POS counter saves with fetch and cannot follow a redirect.
            if ($request->expectsJson()) {
                return response()->json(['message' => __('billing.notice.blocked')], 403);
            }

            // A form that could not be saved is not opened; the page says what still works and how to pay.
            return $request->isMethodSafe()
                ? redirect()->route('panel.subscription.limited')
                : back()->with('error', __('billing.notice.blocked'));
        }

        return $next($request);
    }
}
