<?php

namespace App\Modules\TailorSms\Support;

use RuntimeException;

/** M62.03 A refusal, said in the user's language (lang tailor_sms.errors.<reason>). Added by hand (batch 37). */
final class SmsException extends RuntimeException
{
    /** @param array<string, string|int> $replace */
    public function __construct(public readonly string $reason, public readonly array $replace = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('tailor_sms.errors.'.$this->reason, $this->replace);
    }
}
