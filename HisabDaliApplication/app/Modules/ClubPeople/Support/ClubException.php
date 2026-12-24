<?php

namespace App\Modules\ClubPeople\Support;

use RuntimeException;

/** M51 Something the pages of a club refuse; the words are lang <words>.errors.<reason>. Added by hand (batch 31). */
final class ClubException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'club_gifts')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
