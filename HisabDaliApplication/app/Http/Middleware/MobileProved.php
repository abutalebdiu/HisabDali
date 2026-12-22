<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route middleware "mobile.proved": the signed-in person has shown by a code that the account's number is theirs, else does that first (M01.01, M80.02). Added by hand (batch 19). */
class MobileProved
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null && $request->user()->mobile_verified_at === null) {
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('mobile.prove')->with('status', __('account_otp.prove_first'));
        }

        return $next($request);
    }
}
