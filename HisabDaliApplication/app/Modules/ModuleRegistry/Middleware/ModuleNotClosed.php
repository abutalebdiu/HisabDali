<?php

namespace App\Modules\ModuleRegistry\Middleware;

use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\Sync\Middleware\RequireModule;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M31.03 For the few pages of an older module (M09, M11, M12, M33, M34) whose
 * permission belongs to another one, like the sales settings: closed when the
 * owner has the module off. Pages with the module's own permission need
 * nothing, CheckPermission closes them. Unlike module:M12 it stays open for a
 * type of business that never had the module in its list.
 *
 *     ->middleware(ModuleNotClosed::class.':M12')
 *
 * Added by hand (batch 49).
 */
class ModuleNotClosed
{
    public function handle(Request $request, Closure $next, string $code): Response
    {
        $business = CurrentBusiness::get();

        return $business !== null && BusinessModules::closed($business, $code) ? RequireModule::refuse($business, $request, $code) : $next($request);
    }
}
