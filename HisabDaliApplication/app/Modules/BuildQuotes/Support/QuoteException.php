<?php

namespace App\Modules\BuildQuotes\Support;

use RuntimeException;

/** Something the pages of quotations for big orders refuse; the words are lang build_quotes.errors.<reason>. Added by hand (batch 39). */
final class QuoteException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('build_quotes.errors.'.$this->reason, $this->values);
    }
}
