<?php

namespace App\Modules\BrickDadons\Support;

use RuntimeException;

/** M72.03 Something about a sardar, an agreement or money given ahead that is not possible; the words are lang brick_dadons.errors.<reason>. Added by hand (batch 42). */
final class DadonException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('brick_dadons.errors.'.$this->reason, $this->values);
    }
}
