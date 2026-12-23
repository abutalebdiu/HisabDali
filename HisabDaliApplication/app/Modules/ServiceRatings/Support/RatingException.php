<?php

namespace App\Modules\ServiceRatings\Support;

use RuntimeException;

/** Something ratings and marks refuse; the words are lang service_rating.errors.<reason>. Added by hand (batch 24). */
final class RatingException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'rating')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('service_rating.errors.'.$this->reason, $this->values);
    }
}
