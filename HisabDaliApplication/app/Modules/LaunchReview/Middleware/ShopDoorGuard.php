<?php

namespace App\Modules\LaunchReview\Middleware;

use App\Modules\LaunchReview\Support\ShopDoor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** M26.05 While the shop is closed a visitor sees "opening soon" in place of its pages; until it is launched search engines are asked to stay away. Added by hand (batch 18). */
class ShopDoorGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! ShopDoor::isShopPage($request)) {
            return $next($request);
        }

        $state = ShopDoor::state();

        if ($state === ShopDoor::CLOSED && ! ShopDoor::maySee()) {
            $response = $request->expectsJson() ? response()->json(['message' => __('launch_review.closed.title')], 503) : response()->view('launch_review::closed', [], 503);
            $response->headers->set('Cache-Control', 'no-store, private');
        } else {
            $response = $next($request);
        }

        if ($state !== ShopDoor::OPEN) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
