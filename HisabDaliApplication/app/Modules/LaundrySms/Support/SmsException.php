<?php

namespace App\Modules\LaundrySms\Support;

use RuntimeException;

/** M43.06 A refusal, said in the user's language (lang laundry_sms.errors.<reason>). Added by hand (batch 27). */
final class SmsException extends RuntimeException
{
    /** @param array<string, string|int> $replace */
    public function __construct(public readonly string $reason, public readonly array $replace = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('laundry_sms.errors.'.$this->reason, $this->replace);
    }
}
