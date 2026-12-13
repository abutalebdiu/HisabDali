<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A staff member whose owner gave them a temporary password (BN-08) must
 * pick their own before they can open anything else. Only the change
 * page and log out stay open.
 */
class RequirePasswordChange
{
    private const OPEN = ['password.change', 'password.change.store', 'logout', 'locale.switch'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->must_change_password && ! $request->routeIs(...self::OPEN)) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
