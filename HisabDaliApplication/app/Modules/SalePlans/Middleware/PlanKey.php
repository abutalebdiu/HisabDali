<?php

namespace App\Modules\SalePlans\Middleware;

use App\Modules\SalePlans\Support\PlanShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** M63.05, M71.04 The key has to be that of a module that is on: behind permission:<phone shop>,<furniture>, which takes either. Added by hand (batch 42). */
class PlanKey
{
    public function handle(Request $request, Closure $next, string $what): Response
    {
        abort_unless(PlanShop::may($what), 403);

        return $next($request);
    }
}
