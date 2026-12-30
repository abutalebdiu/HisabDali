<?php

namespace App\Modules\Sms\Support;

use Illuminate\Support\Facades\Http;

/**
 * Bulk SMS BD (INT-01) for business SMS. Written by hand after the
 * company's public API page, read again on 30 December 2026 (batch 50):
 *  - confirmed there: the address /api/smsapi with api_key, senderid,
 *    number and message; the answer 202 = SMS submitted; the errors 1002 to
 *    1032 (words for the ones we meet: lang sms.errors.bulksmsbd_*);
 *  - NOT there: any delivery report. 202 means the company took the SMS, not
 *    that it arrived, so a message ends at "sent" and only a person can say
 *    more (BusinessSms::report by hand). Nothing is built on a guess;
 *  - not seen there: the field "type" and an id of the message in the answer.
 * Never tried with a real key yet (OI-27, OI-180, OI-181).
 *
 * The API key is read from the environment only (BULKSMSBD_API_KEY), never
 * from a file in the repository. It never calls out in tests: there it
 * answers a failure without any request.
 */
final class BulkSmsBdGateway implements SmsGateway
{
    /** Is there a key on this server? Without one nothing can go out. */
    public static function hasKey(): bool
    {
        return self::key() !== '';
    }

    /** Through the config, because env() answers nothing once "artisan config:cache" has run (batch 19). */
    private static function key(): string
    {
        return trim((string) config('hisabdali.sms_business.bulksmsbd.api_key', ''));
    }

    public function send(string $mobile, string $body, ?string $senderId = null): array
    {
        $key = self::key();

        if ($key === '') {
            return ['ok' => false, 'provider_ref' => null, 'error' => 'no_api_key'];
        }

        if (app()->runningUnitTests()) {
            return ['ok' => false, 'provider_ref' => null, 'error' => 'disabled_in_tests'];
        }

        $params = array_filter([
            'api_key' => $key,
            'type' => 'text',
            // The provider wants 8801XXXXXXXXX, without "+".
            'number' => ltrim($mobile, '+'),
            'senderid' => $senderId,
            'message' => $body,
        ], fn ($v) => $v !== null && $v !== '');

        try {
            $response = Http::timeout((int) SmsSettings::get('bulksmsbd.timeout'))
                ->asForm()
                ->post((string) SmsSettings::get('bulksmsbd.url'), $params);
        } catch (\Throwable $e) {
            return ['ok' => false, 'provider_ref' => null, 'error' => 'bulksmsbd_unreachable'];
        }

        $json = (array) ($response->json() ?? []);
        $code = (int) ($json['response_code'] ?? 0);

        if ($response->successful() && $code === 202) {
            $ref = $json['message_id'] ?? $json['msg_id'] ?? null;

            return ['ok' => true, 'provider_ref' => $ref !== null ? mb_substr((string) $ref, 0, 100) : null, 'error' => null];
        }

        return ['ok' => false, 'provider_ref' => null, 'error' => 'bulksmsbd_'.($code ?: $response->status())];
    }
}
