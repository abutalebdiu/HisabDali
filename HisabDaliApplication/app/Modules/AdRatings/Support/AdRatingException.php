<?php

namespace App\Modules\AdRatings\Support;

use RuntimeException;

/** Something that opinions about posters refuse; the words are lang ad_rating.errors.<reason>. Added by hand (batch 24). */
final class AdRatingException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'rating')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('ad_rating.errors.'.$this->reason, $this->values);
    }
}
