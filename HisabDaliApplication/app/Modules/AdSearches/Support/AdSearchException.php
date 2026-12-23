<?php

namespace App\Modules\AdSearches\Support;

use RuntimeException;

/** Something that keeping a search refuses; the words are lang ad_search.errors.<reason>. Added by hand (batch 24). */
final class AdSearchException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'search')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('ad_search.errors.'.$this->reason, $this->values);
    }
}
