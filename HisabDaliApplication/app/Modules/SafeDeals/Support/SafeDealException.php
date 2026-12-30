<?php

namespace App\Modules\SafeDeals\Support;

use RuntimeException;

/** Something safe deals refuse; the words are lang <words>.errors.<reason>. Added by hand (batch 48). */
final class SafeDealException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'deal', public readonly string $words = 'safe_deals')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
