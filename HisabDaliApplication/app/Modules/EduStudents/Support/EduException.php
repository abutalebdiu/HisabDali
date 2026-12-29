<?php

namespace App\Modules\EduStudents\Support;

use RuntimeException;

/** Something the students, classes and consents refuse; the words are lang edu_students.errors.<reason>. Added by hand (batch 43). */
final class EduException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'edu_students')
    {
        parent::__construct($reason);
    }

    /** @param ?string $house a tutor has some words of his own (Houses::say) */
    public function userMessage(?string $house = null): string
    {
        return (string) Houses::say($house ?? Houses::SCHOOL, $this->words.'.errors.'.$this->reason, $this->values);
    }
}
