<?php

namespace App\Modules\DairyCows\Support;

use RuntimeException;



/** Something the pages of cows and milk refuse; the words are lang dairy_cows.errors.<reason>. Added by hand (batch 35). */
final class DairyException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('dairy_cows.errors.'.$this->reason, $this->values);
    }
}
