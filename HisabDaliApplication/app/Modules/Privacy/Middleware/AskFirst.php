<?php

namespace App\Modules\Privacy\Middleware;

use App\Modules\Privacy\Support\Asking;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M26.04 (batch 49) Before the account and the panel open, a signed-in person
 * agrees to new terms or privacy, says whether they are 18 when nobody asked
 * yet, and under 18 brings the guardian's code (FR-M26.04-06): one calm page,
 * account.ask.show. Only a page that is opened is held back. A form that is
 * sent goes through, and so does the page that shows a form again with its
 * errors, so nothing typed is lost. Reading the texts, a copy of the data,
 * deletion, the own devices and logging out stay open (OPEN). Added by hand.
 */
class AskFirst
{
    /** Never held back; FR-M26.04-06. */
    private const OPEN = [
        'account.ask.*', 'account.consents.*', 'account.data_requests.*', 'account.data_exports.*', 'panel.data_exports.*', 'account.deletion.*',
        'account.devices.*', 'account.device_protection.*', 'me.devices.*', 'mobile.*', 'password.change*', 'logout', 'locale.switch',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        // Pictures, files and what a script fetches are parts of a page that was let through.
        if (! $request->isMethod('GET') || $request->ajax() || ! str_contains((string) $request->header('Accept', 'text/html'), 'text/html') || ! $request->hasSession() || ! $this->guards($request)) {
            return $next($request);
        }

        $user = $request->user('web');
        $session = $request->session();

        // A temporary password is changed first; a form that comes back with errors is finished first.
        if ($user === null || $user->must_change_password || $session->has('errors') || $session->hasOldInput() || Asking::settled($session, $user)) {
            return $next($request);
        }

        $session->put(Asking::NEXT, $request->fullUrl());
        $session->reflash();

        return redirect()->route('account.ask.show');
    }

    /** The account, the panel, the delivery agent's pages, and every other page that needs a sign-in. */
    private function guards(Request $request): bool
    {
        if ($request->routeIs(...self::OPEN) || $request->is('admin', 'admin/*', 'api/*')) {
            return false;
        }

        return $request->is('account', 'account/*', 'panel', 'panel/*', 'agent', 'agent/*')
            || collect($request->route()?->gatherMiddleware() ?? [])->contains(fn ($m) => is_string($m) && preg_match('/^auth(:web)?$/', $m) === 1);
    }
}
