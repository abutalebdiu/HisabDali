<?php

namespace App\Modules\AccountSecurity\Support;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Security notices of M01.02, M01.05, M01.06 and M26.04 (NTF-03, NTF-07).
 * Added by hand. security() goes out by SMS for real where the server can
 * send (batch 19, CodeSms::notice). sms() and inApp() are still stand-ins for
 * the others (breaches, data requests): nothing is sent. On a local machine the text is written to the log with
 * the number masked, so a developer can follow the flow; in tests it is
 * kept in Notice::$sent; anywhere else nothing happens. When M22 lands,
 * these two methods call the real senders with the same texts.
 */
class Notice
{
    /** @var list<array{channel: string, to: string, text: string}> */
    public static array $sent = [];

    /** An SMS to a number (security group: always sent, FR-NTF-02). */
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

    /** An in-app note (and push) to a person. */
    public static function inApp(User $user, string $text): void
    {
        self::keep('in_app', (string) $user->getKey(), $text);
    }

    private static function keep(string $channel, string $to, string $text): void
    {
        if (app()->runningUnitTests()) {
            self::$sent[] = ['channel' => $channel, 'to' => $to, 'text' => $text];

            return;
        }

        if (app()->environment('local')) {
            Log::info("Notice stand-in ({$channel}, not sent) to {$to}: {$text}");
        }
    }
}
