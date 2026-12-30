<?php

namespace App\Modules\FishSales\Support;

use RuntimeException;

/** Something a harvest or its sale refuses; the words are lang fish_sales.errors.<reason>. Added by hand (batch 47). */
final class FishSaleException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('fish_sales.errors.'.$this->reason, $this->values);
    }
}
