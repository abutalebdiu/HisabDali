<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every admin page (M24.01):
 *  - signed in on the separate "admin" guard (FR-M24.01-14);
 *  - still an active admin with at least one platform role (FR-M24.01-01);
 *  - the authenticator code passed in this session (FR-M24.01-01, -02);
 *  - ends after 30 minutes without activity or 12 hours after sign-in
 *    (FR-M24.01-05, OI-54 default).
 * Pages carry no-store and frame-deny headers (FR-M24.01-13).
 */
class AdminAccess
{
    public const IDLE_MINUTES = 30;

    public const MAX_HOURS = 12;

    public const MFA_AT = 'admin.mfa_at';

    public const SIGNED_IN_AT = 'admin.signed_in_at';

    public const LAST_SEEN = 'admin.last_seen';

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = Auth::guard('admin')->user();
        $session = $request->session();

        if (! $user) {
            return redirect()->guest(route('admin.login'));
        }

        $now = time();
        $expired = ($now - (int) $session->get(self::LAST_SEEN, 0)) > self::IDLE_MINUTES * 60
            || ($now - (int) $session->get(self::SIGNED_IN_AT, 0)) > self::MAX_HOURS * 3600;

        if (! $user->isPlatformAdmin() || ($session->has(self::MFA_AT) && $expired)) {
            self::signOut($request);

            return redirect()->route('admin.login')->with('error', __('admin_auth.session_ended'));
        }

        if (! $session->has(self::MFA_AT)) {
            return redirect()->route('admin.mfa');
        }

        $session->put(self::LAST_SEEN, $now);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }

    public static function signOut(Request $request): void
    {
        Auth::guard('admin')->logout();
        $request->session()->forget([self::MFA_AT, self::SIGNED_IN_AT, self::LAST_SEEN, 'admin.enrol_secret']);
        $request->session()->regenerate();
    }
}
