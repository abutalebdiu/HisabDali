<?php

namespace App\Modules\FarmerCredits\Support;

use RuntimeException;

/** Something the pages of credit to farmers refuse; the words are lang farmer_credits.errors.<reason>. Added by hand (batch 36). */
final class FarmerException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('farmer_credits.errors.'.$this->reason, $this->values);
    }
}
