<?php

namespace App\Modules\RestWaste\Support;

use RuntimeException;

/** Something the page of wasted food refuses; the words are lang rest_waste.errors.<reason>. Added by hand (batch 46). */
final class WasteException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('rest_waste.errors.'.$this->reason, $this->values);
    }
}
