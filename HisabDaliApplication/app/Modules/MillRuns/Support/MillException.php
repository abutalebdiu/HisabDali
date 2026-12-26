<?php

namespace App\Modules\MillRuns\Support;

use RuntimeException;

/** Something the pages of a rice mill refuse; the words are lang mill_runs.errors.<reason>. Added by hand (batch 37). */
final class MillException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('mill_runs.errors.'.$this->reason, $this->values);
    }
}
