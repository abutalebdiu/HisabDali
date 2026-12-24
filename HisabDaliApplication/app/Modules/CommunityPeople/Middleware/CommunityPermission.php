<?php

namespace App\Modules\CommunityPeople\Middleware;

use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Support\Access\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route check of pages shared by M48 to M51 (alias "community"): community:committee.view,M48,M49 (CommunityAccess::gate). Added by hand (batch 31). */
class CommunityPermission
{
    public function handle(Request $request, Closure $next, string $ending, string ...$modules): Response
    {
        $keys = CommunityAccess::keys($ending, $modules === [] ? null : $modules);

        if (! Access::allowsAny($keys)) {
            abort_if(array_filter($keys, Access::blockedByPlan(...)) !== [], 403, __('billing.not_in_plan'));
            abort(403);
        }

        return $next($request);
    }
}
