<?php

namespace App\Modules\EduDays\Support;

use App\Modules\EduStudents\Support\Houses;
use RuntimeException;

/** M74.03, M75.03 Something the book of lessons refuses; the words are lang edu_days.errors.<reason>. Added by hand (batch 44). */
final class DayException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct('edu_days.'.$reason);
    }

    /** @param ?string $house a tutor has some words of his own (Houses::say) */
    public function userMessage(?string $house = null): string
    {
        return (string) Houses::say($house ?? Houses::COACHING, 'edu_days.errors.'.$this->reason, $this->values);
    }
}
