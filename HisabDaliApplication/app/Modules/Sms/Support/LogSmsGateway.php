<?php

namespace App\Modules\Sms\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The default SMS gateway: sends nothing, writes one log line with the
 * number masked and answers ok. Used on local machines, in tests and
 * until the Bulk SMS BD contract is signed (OI-27, OI-180). Written by hand.
 *
 * In tests the messages are also kept in LogSmsGateway::$sent so other
 * modules' tests can check what would have gone.
 */
final class LogSmsGateway implements SmsGateway
{
    /** @var list<array{mobile: string, body: string, sender_id: string|null}> */
    public static array $sent = [];

    public function send(string $mobile, string $body, ?string $senderId = null): array
    {
        if (app()->runningUnitTests()) {
            self::$sent[] = ['mobile' => $mobile, 'body' => $body, 'sender_id' => $senderId];
        } else {
            $digits = preg_replace('/\D/', '', $mobile) ?? '';
            $masked = strlen($digits) > 4 ? str_repeat('•', strlen($digits) - 4).substr($digits, -4) : $digits;
            Log::info("Business SMS (log gateway, not sent) to {$masked}: {$body}");
        }

        return ['ok' => true, 'provider_ref' => 'log-'.Str::uuid(), 'error' => null];
    }
}
