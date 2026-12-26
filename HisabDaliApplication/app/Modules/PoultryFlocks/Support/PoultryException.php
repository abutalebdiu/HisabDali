<?php

namespace App\Modules\PoultryFlocks\Support;

use RuntimeException;

/** Something the pages of a poultry farm refuse; the words are lang poultry_flocks.errors.<reason>. Added by hand (batch 35). */
final class PoultryException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('poultry_flocks.errors.'.$this->reason, $this->values);
    }
}
