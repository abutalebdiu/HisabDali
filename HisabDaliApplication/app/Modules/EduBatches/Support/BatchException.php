<?php

namespace App\Modules\EduBatches\Support;

use App\Modules\EduStudents\Support\Houses;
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

    /** @param ?string $house a tutor has some words of his own (Houses::say) */
    public function userMessage(?string $house = null): string
    {
        return (string) Houses::say($house ?? Houses::COACHING, 'coaching_batches.errors.'.$this->reason, $this->values);
    }
}
