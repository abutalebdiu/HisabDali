<?php

namespace App\Modules\CommunityPeople\Support;

use RuntimeException;

/** Something the lists of members and donors or a committee refuse; the words are lang <file>.errors.<reason>. Added by hand (batch 29). */
final class CommunityException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'community', public readonly string $words = 'community_people')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
