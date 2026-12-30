<?php

namespace App\Modules\FishArots\Support;

use RuntimeException;

/** Something the pages of arotdars refuse; the words are lang fish_arots.errors.<reason>. Added by hand (batch 47). */
final class ArotException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('fish_arots.errors.'.$this->reason, $this->values);
    }
}
