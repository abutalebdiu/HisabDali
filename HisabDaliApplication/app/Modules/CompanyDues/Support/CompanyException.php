<?php

namespace App\Modules\CompanyDues\Support;

use RuntimeException;

/** Something the pages of companies refuse; the words are lang company_dues.errors.<reason>. Added by hand (batch 36). */
final class CompanyException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('company_dues.errors.'.$this->reason, $this->values);
    }
}
