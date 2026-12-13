<?php

namespace App\Modules\Labour\Support;

use App\Support\Access\CurrentBusiness;
use App\Support\Fields\CustomFields;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route check that a module is switched on for the open business
 * (SRS M31.03 / M31.04: when agri.labor is off the worker, attendance,
 * wage and machinery screens are hidden; posted entries stay in the
 * books). Used by class name, so no alias is needed:
 *
 *     ->middleware(RequireModule::class.':M07')
 *
 * Several codes may be given ("M07,M79"): any one is enough.
 */
class RequireModule
{
    public function handle(Request $request, Closure $next, string ...$codes): Response
    {
        $business = CurrentBusiness::get();

        if ($business === null || ! self::on($codes)) {
            return redirect()->route('panel.home')->with('error', __('workers.module_off'));
        }

        return $next($request);
    }

    /** True when any of the codes is on for the open business (switched on and reaching its district). */
    public static function on(array $codes = []): bool
    {
        $business = CurrentBusiness::get();

        if ($business === null) {
            return false;
        }

        $codes = $codes === [] ? [(string) LabourSettings::get('module')] : $codes;

        return array_intersect($codes, CustomFields::modulesOn($business)) !== [];
    }
}
