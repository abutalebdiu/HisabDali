<?php

namespace App\Modules\Depreciation\Support;

use RuntimeException;

/** Something depreciation refuses; the words are lang depreciation.errors.<reason>. Added by hand (batch 25). */
final class DepreciationException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'book')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('depreciation.errors.'.$this->reason, $this->values);
    }
}
