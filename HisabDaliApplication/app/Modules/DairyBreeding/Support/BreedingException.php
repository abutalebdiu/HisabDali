<?php

namespace App\Modules\DairyBreeding\Support;

use RuntimeException;

/** Something the page of breeding refuses; the words are lang dairy_breeding.errors.<reason>. Added by hand (batch 35). */
final class BreedingException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('dairy_breeding.errors.'.$this->reason, $this->values);
    }
}
