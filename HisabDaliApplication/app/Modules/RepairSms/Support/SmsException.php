<?php

namespace App\Modules\RepairSms\Support;

use RuntimeException;

/** M63.03 A refusal, said in the user's language (lang repair_sms.errors.<reason>). Added by hand (batch 38). */
final class SmsException extends RuntimeException
{
    /** @param array<string, string|int> $replace */
    public function __construct(public readonly string $reason, public readonly array $replace = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('repair_sms.errors.'.$this->reason, $this->replace);
    }
}
