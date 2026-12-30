<?php

namespace App\Modules\SafeDeals\Middleware;

use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Support\SafeDealGate;
use Closure;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** M80.18 While safe deals are shut their pages are not there, for guests and half-filled forms too; only whoever has a deal goes on to finish it. Asked before the sign-in and the forms: the interface gives it the place of "auth", which stands behind it. Added by hand (batch 48). */
final class SafeDealDoor implements AuthenticatesRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');
        SafeDealGate::open() || ($user !== null && SafeDeal::query()->ofPerson($user)->exists()) || abort(404);

        return $next($request);
    }
}
