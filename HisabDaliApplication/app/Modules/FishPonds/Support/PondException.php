<?php

namespace App\Modules\FishPonds\Support;

use RuntimeException;

/** Something the pages of FishPonds refuse; the words are lang fish_ponds.errors.<reason>. Added by hand (batch 47). */
final class PondException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('fish_ponds.errors.'.$this->reason, $this->values);
    }
}
