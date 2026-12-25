<?php

namespace App\Modules\MyPapers\Support;

use RuntimeException;

/** Something the pages of the own papers refuse; the words are lang my_papers.errors.<reason>. Added by hand (batch 34). */
final class PaperException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('my_papers.errors.'.$this->reason, $this->values);
    }
}
