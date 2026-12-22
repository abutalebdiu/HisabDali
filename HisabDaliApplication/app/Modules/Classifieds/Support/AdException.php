<?php

namespace App\Modules\Classifieds\Support;

use RuntimeException;

/** Something Ads refuses; the words are lang classifieds.errors.<reason>. Added by hand (batch 19). */
final class AdException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'ad')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('classifieds.errors.'.$this->reason, $this->values);
    }
}
