<?php

namespace App\Modules\Pos\Support;

use RuntimeException;

/**
 * A POS rule refused a step. The message key is under pos.errors.* (or
 * outlets.errors.* with $langFile = 'outlets'); field is the form field it
 * belongs to. Added by hand (batch 9).
 */
class PosException extends RuntimeException
{
    public function __construct(private readonly string $key, private readonly array $values = [], private readonly string $field = 'items', private readonly string $langFile = 'pos')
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
        return (string) __($this->langFile.'.errors.'.$this->key, $this->values);
    }
}
