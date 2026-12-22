<?php

namespace App\Modules\YearClose\Support;

use RuntimeException;

/** M13.20 A step the rules refuse; the words are lang "year_close.errors.<reason>", shown under $field. Added by hand (batch 21). */
final class YearCloseException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'year')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('year_close.errors.'.$this->reason, $this->values);
    }
}
