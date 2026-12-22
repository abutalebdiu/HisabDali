<?php

namespace App\Modules\LaunchReview\Support;

use RuntimeException;

/** M26.05 Why a step of the review is refused; words in lang launch_review.errors.*. Added by hand (batch 18). */
final class LaunchException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('launch_review.errors.'.$this->reason, $this->values);
    }
}
