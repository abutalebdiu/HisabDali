<?php

namespace App\Modules\FatSales\Support;

use RuntimeException;

/** Something a sale of fattened animals refuses; the words are lang fat_sales.errors.<reason>. Added by hand (batch 36). */
final class FatSaleException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('fat_sales.errors.'.$this->reason, $this->values);
    }
}
