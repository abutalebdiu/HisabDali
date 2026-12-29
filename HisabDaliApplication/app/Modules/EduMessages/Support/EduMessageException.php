<?php

namespace App\Modules\EduMessages\Support;

use RuntimeException;

/** M73.03 Why no SMS can go to a guardian: lang edu_messages.errors.<reason>, at the box $field. Added by hand (batch 43). */
final class EduMessageException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'pick')
    {
        parent::__construct('edu_messages.'.$reason);
    }

    public function userMessage(): string
    {
        return (string) __('edu_messages.errors.'.$this->reason, $this->values);
    }
}
