<?php

namespace App\Modules\Privacy\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * M26.04 (batch 49) The state of the page before the account: whether this
 * visit has anything left to ask, and until when it may wait. What was found
 * settled stays so in the session for some minutes, so that pages do not ask
 * the database each time; a new version of the terms is therefore asked for
 * within config privacy.look_again_minutes. Added by hand.
 */
final class Asking
{
    /** Session: nothing to ask until this moment, for this person. */
    public const SETTLED = 'privacy.settled';

    /** Session: the page somebody was going to. */
    public const NEXT = 'privacy.next';

    public static function settled(Session $session, User $user): bool
    {
        $kept = $session->get(self::SETTLED);

        if (is_array($kept) && ($kept[0] ?? null) === (string) $user->getKey() && (int) ($kept[1] ?? 0) > now()->getTimestamp() && Age::asked($user)) {
            return true;
        }

        if (Consents::needs($user) !== ['policies' => [], 'age' => false, 'guardian' => false]) {
            return false;
        }

        self::settle($session, $user, (int) Consents::setting('look_again_minutes', 10));

        return true;
    }

    /** A page for grown-ups was opened by somebody nobody asked: the question first, and then back to that page. */
    public static function first(Request $request): RedirectResponse
    {
        $request->session()->put(self::NEXT, $request->fullUrl());

        return redirect()->route('account.ask.show');
    }

    public static function settle(Session $session, User $user, int $minutes): void
    {
        $session->put(self::SETTLED, [(string) $user->getKey(), now()->addMinutes($minutes)->getTimestamp()]);
    }

    /**
     * May this wait until another visit? Only the guardian's code, for some
     * days after the answer, or as long as this server cannot send codes at
     * all: nobody is shut out of their own books for that.
     */
    public static function mayWait(User $user): bool
    {
        return (bool) $user->is_minor && Consents::needs($user)['guardian'] && (! Age::graceOver($user) || ! CodeSms::ready());
    }
}
