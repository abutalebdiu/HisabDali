<?php

namespace App\Modules\EduPay\Support;

use RuntimeException;

/** Something the pay of teachers refuses; the words are lang edu_pay.errors.<reason>. Added by hand (batch 44). */
final class PayException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('edu_pay.errors.'.$this->reason, $this->values);
    }
}
