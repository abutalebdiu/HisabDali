<?php

namespace App\Http\Middleware;

use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\Sync\Middleware\RequireModule;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route check for one permission key: ->middleware('permission:core.business.member.view').
 * Missing key: 403 (FR-M02.03-R06). Hiding buttons is only a convenience.
 * Several keys (permission:a,b; batch 31): any one of them is enough.
 */
class CheckPermission
{
    public function handle(Request $request, Closure $next, string ...$keys): Response
    {
        if (! Access::allowsAny($keys)) {
            // M31.03 (batch 49): the module of this page is off for the business: back to the dashboard with a word, like module:.
            $business = CurrentBusiness::get();
            $closed = array_map(fn (string $key) => BusinessModules::closedBy($business, $key), $keys);
            if ($closed !== [] && ! in_array(null, $closed, true)) {
                return RequireModule::refuse($business, $request, $closed[0]);
            }

            // M32.01: say it plainly when only the plan is in the way.
            abort_if(array_filter($keys, Access::blockedByPlan(...)) !== [], 403, __('billing.not_in_plan'));
            abort(403);
        }

        return $next($request);
    }
}
