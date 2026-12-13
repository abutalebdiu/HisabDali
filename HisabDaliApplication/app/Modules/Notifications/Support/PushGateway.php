<?php

namespace App\Modules\Notifications\Support;

use App\Modules\AccountSecurity\Models\UserDevice;

/**
 * M22.02 The one way to a phone's push service (FR-M22.02-01: only Notify
 * calls it). Added by hand. Bound in the container; LogPushGateway is the
 * stand-in until FCM exists (config hisabdali.notifications.push_driver =
 * "log"). An FCM gateway sends the payload as a data-only message with
 * the time-to-live and priority given.
 */
interface PushGateway
{
    /**
     * @param  array{nid: string, b: ?string, route: ?string, text: string}  $payload  the whole message (FR-M22.02-04)
     * @return array{ok: bool, ref: ?string, error: ?string} error "invalid_token" clears the device's token
     */
    public function send(UserDevice $device, array $payload, int $ttlSeconds, bool $urgent): array;
}
