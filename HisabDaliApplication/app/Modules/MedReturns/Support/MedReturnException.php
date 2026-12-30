<?php

namespace App\Modules\MedReturns\Support;

use RuntimeException;

/** Something the pages of returned medicine refuse; the words are lang med_returns.errors.<reason>. Added by hand (batch 46). */
final class MedReturnException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('med_returns.errors.'.$this->reason, $this->values);
    }
}
