<?php

namespace App\Modules\MfsFloats\Support;

use RuntimeException;

/**
 * Something the books of an agent refuse (M65). The words are lang
 * <file>.errors.<reason>: mfs_floats, mfs_entries or mfs_days. Added by hand
 * (batch 39).
 */
final class MfsException extends RuntimeException
{
    /** The lang file of the words ($file itself is taken by every Exception). */
    public readonly string $words;

    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', string $file = 'mfs_floats')
    {
        $this->words = $file;
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
