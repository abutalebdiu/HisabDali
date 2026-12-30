<?php

namespace App\Modules\DataRetention\Support;

use RuntimeException;

/** M26.06 Something about the keeping periods that cannot be done; $reason is a key of retention_plan.errors. Added by hand (batch 49). */
final class RetentionException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [])
    {
        parent::__construct('retention: '.$reason);
    }

    public function userMessage(): string
    {
        return (string) __('retention_plan.errors.'.$this->reason, $this->values);
    }
}
