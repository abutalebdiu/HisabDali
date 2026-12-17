<?php

namespace App\Modules\PriceLists\Support;

use RuntimeException;

/**
 * A price list rule refused a change. The message key is under
 * price_lists.errors.*; field is the form field it belongs to. Added by
 * hand (batch 9).
 */
class PriceListException extends RuntimeException
{
    public function __construct(private readonly string $key, private readonly array $values = [], private readonly string $field = 'name')
    {
        parent::__construct($key);
    }

    public function key(): string
    {
        return $this->key;
    }

    public function field(): string
    {
        return $this->field;
    }

    public function userMessage(): string
    {
        return (string) __('price_lists.errors.'.$this->key, $this->values);
    }
}
