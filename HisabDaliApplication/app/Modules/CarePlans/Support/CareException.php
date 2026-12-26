<?php

namespace App\Modules\CarePlans\Support;

use RuntimeException;

/** Something the pages of vaccine plans refuse; the words are lang care_plans.errors.<reason>. Added by hand (batch 35). */
final class CareException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('care_plans.errors.'.$this->reason, $this->values);
    }
}
