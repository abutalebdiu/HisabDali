<?php

namespace App\Modules\Notifications\Support;

use App\Modules\AccountSecurity\Models\UserDevice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * STAND-IN push gateway until FCM is set up (M22.02, batch 7 report). Sends
 * nothing: writes one log line with the device code and the payload's
 * notification ID (never the token or the text), and answers "accepted",
 * so the push row becomes "sent" with provider_ref "log:…". In tests the
 * payloads are kept in LogPushGateway::$sent. Added by hand.
 */
final class LogPushGateway implements PushGateway
{
    /** @var list<array{device: string, payload: array, ttl: int, urgent: bool}> */
    public static array $sent = [];

    public function send(UserDevice $device, array $payload, int $ttlSeconds, bool $urgent): array
    {
        if (app()->runningUnitTests()) {
            self::$sent[] = ['device' => (string) $device->getKey(), 'payload' => $payload, 'ttl' => $ttlSeconds, 'urgent' => $urgent];
        } else {
            Log::info('notifications.push (log gateway, not sent)', ['device_code' => $device->device_code, 'nid' => $payload['nid'] ?? null, 'urgent' => $urgent]);
        }

        return ['ok' => true, 'ref' => 'log:'.Str::lower(Str::random(12)), 'error' => null];
    }
}
