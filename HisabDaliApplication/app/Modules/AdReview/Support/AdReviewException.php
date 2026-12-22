<?php

namespace App\Modules\AdReview\Support;

use RuntimeException;

/** Something the review, the reports or the penalties refuse; the words are lang ad_review.errors.<reason>. Added by hand (batch 20). */
final class AdReviewException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'ad')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('ad_review.errors.'.$this->reason, $this->values);
    }
}
