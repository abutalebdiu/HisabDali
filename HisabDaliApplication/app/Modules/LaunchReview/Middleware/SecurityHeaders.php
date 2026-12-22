<?php

namespace App\Modules\LaunchReview\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M26.05 What every page tells the browser: do not guess what kind of file
 * it is, do not show the page inside another site, do not pass whole
 * addresses on to other sites, and come back only over https. A page that
 * says it more strictly itself keeps its own. Added by hand (batch 18).
 */
class SecurityHeaders
{
    public const HEADERS = ['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN', 'Referrer-Policy' => 'strict-origin-when-cross-origin'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->has($name) || $response->headers->set($name, $value);
        }

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->has('Strict-Transport-Security') || $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
