<?php

namespace App\Modules\Sms\Support;

use Illuminate\Support\Facades\Http;

/**
 * Bulk SMS BD (INT-01) for business SMS. Stand-in written by hand: the
 * request below follows the provider's public HTTP API (api_key, type,
 * number, senderid, message; answer response_code 202 when accepted) and
 * is [UNVERIFIED] until the contract and its documents arrive (OI-27,
 * OI-180, OI-181).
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
