<?php

namespace App\Modules\CompanyDues\Middleware;

use App\Modules\CompanyDues\Support\CompanySettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** M60.03, M83.04 The key has to be that of a module that is on: behind permission:<feed shop>,<pharmacy>, which takes either (as SalePlans\Middleware\PlanKey). Added by hand (batch 46). */
class CompanyKey
{
    public function handle(Request $request, Closure $next, string $what): Response
    {
        abort_unless(CompanySettings::may($what), 403);

        return $next($request);
    }
}
