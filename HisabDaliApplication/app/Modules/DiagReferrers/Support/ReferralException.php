<?php

namespace App\Modules\DiagReferrers\Support;

use RuntimeException;

/** Something the accounts of referring doctors refuse; the words are lang <words>.errors.<reason>. Added by hand (batch 45). */
final class ReferralException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'diag_referrers')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
