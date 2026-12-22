<?php

namespace App\Modules\Disputes\Support;

use RuntimeException;

/** Something Disputes refuses; the words are lang dispute.errors.<reason>. Added by hand (batch 16). */
final class DisputeException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'dispute')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('dispute.errors.'.$this->reason, $this->values);
    }
}
