<?php

namespace App\Modules\FarmCases\Support;

use RuntimeException;

/** Something refused about a question to an expert; the words are lang farm_cases.errors.<reason>. Added by hand (batch 25). */
final class CaseException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'body')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('farm_cases.errors.'.$this->reason, $this->values);
    }
}
