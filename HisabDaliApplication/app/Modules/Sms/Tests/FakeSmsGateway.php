<?php

namespace App\Modules\Sms\Tests;

use App\Modules\Sms\Support\SmsGateway;

/** A gateway for tests: keeps what would go out; $refuse says no to every number, or to those listed. Bound, it makes the server one that can send. Added by hand (batch 49). */
class FakeSmsGateway implements SmsGateway
{
    /** @var list<array{to: string, body: string}> */
    public array $sent = [];

    /** @var bool|list<string> last digits of numbers */
    public bool|array $refuse = false;

    /** Called before each SMS. */
    public ?\Closure $before = null;

    public function send(string $mobile, string $body, ?string $senderId = null): array
    {
        $this->before && ($this->before)($mobile);

        if ($this->refuse === true || (is_array($this->refuse) && in_array(substr($mobile, -4), $this->refuse, true))) {
            return ['ok' => false, 'provider_ref' => null, 'error' => 'gateway_failed'];
        }

        $this->sent[] = ['to' => $mobile, 'body' => $body];

        return ['ok' => true, 'provider_ref' => 'fake', 'error' => null];
    }
}
