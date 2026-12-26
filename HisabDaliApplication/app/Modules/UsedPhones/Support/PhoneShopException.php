<?php

namespace App\Modules\UsedPhones\Support;

use RuntimeException;

/** Something the pages of used phones and of selling by instalments refuse: $key is "file.reason", the words are lang <file>.errors.<reason>. Shared by UsedPhones and SalePlans. Added by hand (batch 38). */
final class PhoneShopException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $key, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($key);
    }

    public function reason(): string
    {
        return substr($this->key, strpos($this->key, '.') + 1);
    }

    public function userMessage(): string
    {
        return (string) __(preg_replace('/\./', '.errors.', $this->key, 1), $this->values);
    }
}
