<?php

namespace App\Modules\BrickSeasons\Support;

use RuntimeException;

/** Something the pages of a brick kiln refuse; the words are lang <words>.errors.<reason>. Added by hand (batch 42). */
final class BrickException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'brick_seasons')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
