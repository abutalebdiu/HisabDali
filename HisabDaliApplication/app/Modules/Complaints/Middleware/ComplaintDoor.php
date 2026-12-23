<?php

namespace App\Modules\Complaints\Middleware;

use App\Http\Middleware\CheckPermission;
use App\Modules\Complaints\Support\ComplaintAccess;
use App\Modules\Sync\Middleware\RequireModule;
use App\Support\Access\CurrentBusiness;
use App\Support\Fields\CustomFields;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M20.01, M81.15 The door of /panel/complaints: open for one who may see
 * online orders where M15 is on, and for one who may see service bookings
 * where M81 is on. The two old checks do the rest: `module:` (also: a
 * suspended business writes nothing) and then `permission:`. Which of the
 * complaints they see is ComplaintAccess::ofPanel. Added by hand (batch 23).
 */
class ComplaintDoor
{
    public function handle(Request $request, Closure $next, string $do = 'read'): Response
    {
        $answer = $do === 'answer';
        $ways = ComplaintAccess::PANEL;
        $on = ($business = CurrentBusiness::get()) === null ? [] : CustomFields::modulesOn($business);
        $way = $ways[ComplaintAccess::panel($answer)[0] ?? (in_array('M15', $on, true) || ! in_array('M81', $on, true) ? 'order' : 'service')];

        return app(RequireModule::class)->handle($request, fn (Request $r) => app(CheckPermission::class)->handle($r, $next, $way[$answer ? 2 : 1]), $way[0]);
    }
}
