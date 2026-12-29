<?php

namespace App\Modules\EduBatches\Support;

use RuntimeException;

/**
 * M74.01 Something the pages of batches refuse; the words are lang
 * coaching_batches.errors.<reason>. With "ask" it is no refusal: it is said
 * first and done after a yes (the field "same"). Added by hand (batch 43).
 */
final class BatchException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly bool $ask = false)
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('coaching_batches.errors.'.$this->reason, $this->values);
    }
}
