<?php

namespace App\Modules\TailorMeasures\Support;

use RuntimeException;

/** Something the tailor's pages refuse, said in the user's language: $key is "file.reason" and the words are lang <file>.errors.<reason>. Shared by TailorOrders, TailorWork and TailorSms. Added by hand (batch 37). */
final class TailorException extends RuntimeException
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
