<?php

namespace App\Modules\ConLabour\Support;

use RuntimeException;

/** Something the labour of a contractor refuses; the words are lang con_labour.errors.<reason>. Added by hand (batch 28). */
final class LabourException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'labour')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('con_labour.errors.'.$this->reason, $this->values);
    }
}
