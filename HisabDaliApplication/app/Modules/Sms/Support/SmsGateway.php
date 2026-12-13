<?php

namespace App\Modules\Sms\Support;

/**
 * An SMS provider for business SMS (M22.06). Part of the batch-5 SMS
 * contract. Written by hand.
 *
 * send() gets the number as "+8801XXXXXXXXX" and the final text, and
 * answers ['ok' => bool, 'provider_ref' => ?string, 'error' => ?string].
 * It must not throw for a refused message; BusinessSms also turns an
 * exception into a failure and gives the segments back.
 *
 * Bound in the container as SmsGateway (see the batch report, SHARED
 * CHANGES); without a binding BusinessSms uses SmsGateways::make().
 * Tests swap in their own: $this->app->instance(SmsGateway::class, $fake).
 */
interface SmsGateway
{
    /** @return array{ok: bool, provider_ref?: string|null, error?: string|null} */
    public function send(string $mobile, string $body, ?string $senderId = null): array;
}
