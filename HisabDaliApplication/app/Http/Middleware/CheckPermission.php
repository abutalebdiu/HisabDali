<?php

namespace App\Http\Middleware;

use App\Support\Access\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route check for one permission key: ->middleware('permission:core.business.member.view').
 * Missing key: 403 (FR-M02.03-R06). Hiding buttons is only a convenience.
 */
class CheckPermission
{
    public function handle(Request $request, Closure $next, string $key): Response
    {
        abort_unless(Access::allows($key), 403);

        return $next($request);
    }
}
