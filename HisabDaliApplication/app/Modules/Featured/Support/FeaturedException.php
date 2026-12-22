<?php

namespace App\Modules\Featured\Support;

use RuntimeException;

/** M21.03 Why a product cannot be put in front; the words are featured.errors.*. Added by hand (batch 18). */
class FeaturedException extends RuntimeException
{
    /** @param array<string, string> $with */
    public function __construct(public readonly string $reason, public readonly array $with = [], public readonly string $field = 'state')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('featured.errors.'.$this->reason, $this->with);
    }
}
