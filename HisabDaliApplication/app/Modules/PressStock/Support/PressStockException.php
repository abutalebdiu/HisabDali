<?php

namespace App\Modules\PressStock\Support;

use RuntimeException;

/** Something the pages of paper and ink refuse; the words are lang press_stock.errors.<reason>. Added by hand (batch 29). */
final class PressStockException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('press_stock.errors.'.$this->reason, $this->values);
    }
}
