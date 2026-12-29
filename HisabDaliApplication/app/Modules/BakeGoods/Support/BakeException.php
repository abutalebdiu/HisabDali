<?php

namespace App\Modules\BakeGoods\Support;

use RuntimeException;

/** Something the pages of a bakery refuse; the words are lang <words>.errors.<reason>. Added by hand (batch 40). */
final class BakeException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'bake_goods')
    {
        parent::__construct($reason);
    }

    /** The same refusal at another field of a form with many rows. */
    public function at(string $field): self
    {
        return new self($this->reason, $this->values, $field, $this->words);
    }

    public function userMessage(): string
    {
        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
