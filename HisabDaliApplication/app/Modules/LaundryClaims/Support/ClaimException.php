<?php

namespace App\Modules\LaundryClaims\Support;

use RuntimeException;

/** M43.05 A refusal about a claim, said in the user's language (lang laundry_claims.errors.<reason>). Added by hand (batch 27). */
final class ClaimException extends RuntimeException
{
    /** @param array<string, string|int> $replace */
    public function __construct(public readonly string $reason, public readonly array $replace = [], public readonly string $field = 'agreed')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('laundry_claims.errors.'.$this->reason, $this->replace);
    }
}
