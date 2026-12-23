<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * "throttle:20,1" counts each page for itself. The framework keeps one
 * counter per person for every route that names no prefix, so twenty saved
 * addresses in a minute also shut the page for a password or a photo, whose
 * limit is lower. A route with a prefix of its own ("throttle:20,1,ads")
 * shares it with the routes of the same prefix, as before; named limiters are
 * not touched.
 *
 * Registered as "throttle" in bootstrap/app.php. Added by hand (batch 22).
 */
class ThrottleEachPage extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        if ($prefix === '' && is_numeric($maxAttempts) && ($route = $request->route()) !== null) {
            $prefix = 'page:'.($route->getName() ?? implode(',', $route->methods()).' '.$route->uri()).'|';
        }

        // The number of arguments decides whether the first one is the name of a limiter.
        return is_numeric($maxAttempts) ? parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix) : parent::handle($request, $next, $maxAttempts);
    }
}
