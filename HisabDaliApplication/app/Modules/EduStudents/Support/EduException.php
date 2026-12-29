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

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
