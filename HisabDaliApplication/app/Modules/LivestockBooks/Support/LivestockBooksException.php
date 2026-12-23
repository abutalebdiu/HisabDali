<?php

namespace App\Modules\LivestockBooks\Support;

use RuntimeException;

/** Something the money of animals refuses; the words are lang livestock_books.errors.<reason>. Added by hand (batch 25). */
final class LivestockBooksException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'unit')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('livestock_books.errors.'.$this->reason, $this->values);
    }
}
