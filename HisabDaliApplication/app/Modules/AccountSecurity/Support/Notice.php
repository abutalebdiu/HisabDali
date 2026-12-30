<?php

namespace App\Modules\AccountSecurity\Support;

use App\Models\User;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\Log;

/**
 * Notices about a person's own account: M01.02, M01.05, M01.06, M26.04, M26.08
 * (NTF-03, NTF-07). Added by hand; the in-app part is real since batch 49.
 *  - inApp(): a row in the person's notices (/account/notices and the bell,
 *    security group, cannot be switched off) and a push that says nothing of
 *    what it is about;
 *  - security(): an SMS about the person's own account, paid by HisabDali,
 *    where the server can send (CodeSms::notice);
 *  - sms(): NOT sent. An SMS HisabDali pays for is a code, a security notice
 *    or something an admin starts; everything else stays in the app. Kept so
 *    that a developer sees in the local log what a caller wanted to say.
 * Tests find every text in Notice::$sent.
 */
class Notice
{
    /** @var list<array{channel: string, to: string, text: string}> */
    public static array $sent = [];

    /** A text that is not sent: see above. Use security() for the person's own account. */
    public static function sms(?string $mobile, string $text): void
    {
        if ($mobile === null || $mobile === '') {
            return;
        }

        self::keep('sms', Mobile::masked($mobile), $text);
    }

    /** An SMS about the person's own account (password or number changed, account to be deleted): sent for real. */
    public static function security(?string $mobile, string $text, string $purpose = 'account'): void
    {
        self::sms($mobile, $text);

        if ($mobile !== null && $mobile !== '') {
            CodeSms::notice($purpose, $mobile, $text);
        }
    }

    /** The same, sent at once: true only when the gateway took it. For a caller that tries again itself (M26.08). */
    public static function securityNow(?string $mobile, string $text, string $purpose): bool
    {
        self::sms($mobile, $text);

        return $mobile !== null && $mobile !== '' && CodeSms::now($purpose, $mobile, $text);
    }

    /**
     * An in-app note (and push) to a person, whatever business is open. $more
     * where the caller needs it: type (config notifications.types), title,
     * url (a path on this site), pinned, dedupe (the same key is told once),
     * push (false: none).
     * Undone with the transaction it stands in. True: a new row was written.
     *
     * @param  array{type?: string, title?: string|array<string, string>, url?: ?string, pinned?: bool, dedupe?: ?string, push?: bool}  $more
     */
    public static function inApp(User $user, string $text, array $more = []): bool
    {
        $title = $more['title'] ?? null;

        if (app()->runningUnitTests()) {
            self::keep('in_app', (string) $user->getKey(), (is_string($title) ? $title."\n\n" : '').$text);
        }

        return Notify::send(null, [(string) $user->getKey()], $more['type'] ?? 'security.account', [
            // The text goes in as a value, so a { in it stays as it was typed.
            'body' => '{text}', 'text' => $text, '_dedupe' => $more['dedupe'] ?? null, '_pinned' => $more['pinned'] ?? false, '_no_push' => ! ($more['push'] ?? true),
        ] + ($title === null ? ['title_key' => 'my_notices.account_title'] : ['title' => $title]), $more['url'] ?? null) > 0;
    }

    private static function keep(string $channel, string $to, string $text): void
    {
        if (app()->runningUnitTests()) {
            self::$sent[] = ['channel' => $channel, 'to' => $to, 'text' => $text];

            return;
        }

        if (app()->environment('local')) {
            Log::info("Notice ({$channel}, not sent) to {$to}: {$text}");
        }
    }
}
