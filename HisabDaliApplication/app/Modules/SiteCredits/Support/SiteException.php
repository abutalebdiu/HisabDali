<?php

namespace App\Modules\SiteCredits\Support;

use RuntimeException;

/** Something the pages of sites refuse; the words are lang site_credits.errors.<reason>. Added by hand (batch 38). */
final class SiteException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('site_credits.errors.'.$this->reason, $this->values);
    }
}
