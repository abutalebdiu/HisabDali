<?php

namespace App\Modules\CoopMembers\Support;

use RuntimeException;

/** Something an association (M49) refuses; the words are lang <words>.errors.<reason>, shown at the field. Added by hand (batch 30). */
final class CoopException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'coop', public readonly string $words = 'coop_members')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
